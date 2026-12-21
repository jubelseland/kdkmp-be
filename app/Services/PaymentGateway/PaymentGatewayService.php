<?php

namespace App\Services\PaymentGateway;

use App\Contracts\PaymentGatewayProvider;
use App\Enums\PaymentMode;
use App\Helpers\Money;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
use App\Support\BtnExternalId;
use App\Support\VirtualAccountNumberGenerator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PaymentGatewayService
{
    public function __construct(
        protected VirtualAccountAllocator $allocator,
    ) {}

    public function resolveProvider(PaymentMethod $paymentMethod): PaymentGatewayProvider
    {
        $provider = (string) data_get($paymentMethod->account_details, 'provider', '');
        $channel = (string) data_get($paymentMethod->account_details, 'channel', $paymentMethod->type);

        return match ([$provider, $channel]) {
            ['btn', 'virtual_account'] => app(BtnVaProvider::class),
            default => throw new RuntimeException('Provider pembayaran otomatis tidak didukung.'),
        };
    }

    public function initiate(
        PaymentMethod $paymentMethod,
        Model $payable,
        Member|User $member,
        float $amount,
        ?string $description = null,
    ): PaymentGatewaySession {
        if (! config('services.btn.va_enabled')) {
            throw new RuntimeException('Pembayaran Virtual Account sedang tidak tersedia.');
        }

        if (! $paymentMethod->isAutomatic()) {
            throw new RuntimeException('Metode pembayaran bukan mode otomatis.');
        }

        if ($paymentMethod->cooperative_id !== $member->cooperative_id) {
            throw new RuntimeException('Metode pembayaran tidak valid untuk koperasi anggota.');
        }

        if (! $paymentMethod->is_active) {
            throw new RuntimeException('Metode pembayaran tidak aktif.');
        }

        $provider = $this->resolveProvider($paymentMethod);
        $idempotencyKey = $this->idempotencyKey($provider->provider(), $payable);

        $existing = PaymentGatewaySession::query()
            ->where('idempotency_key', $idempotencyKey)
            ->whereIn('status', [
                PaymentGatewaySession::STATUS_INITIATING,
                PaymentGatewaySession::STATUS_PENDING,
                PaymentGatewaySession::STATUS_FAILED,
            ])
            ->first();

        if ($existing?->isPending() && $existing->hasPassedExpiry($this->expiryGraceSeconds())) {
            $existing = $this->expireIfPastDue($existing);
        }

        if ($existing?->isPending()) {
            return $existing;
        }

        $this->assertPayableAwaitingPayment($payable);

        $metadata = $this->buildMetadata($payable);
        $resolvedDescription = $description ?? $metadata['description'];

        $session = DB::transaction(function () use (
            $paymentMethod,
            $payable,
            $member,
            $amount,
            $provider,
            $idempotencyKey,
        ): PaymentGatewaySession {
            $member->newQuery()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $existingLocked = PaymentGatewaySession::query()
                ->where('idempotency_key', $idempotencyKey)
                ->whereIn('status', [
                    PaymentGatewaySession::STATUS_INITIATING,
                    PaymentGatewaySession::STATUS_PENDING,
                    PaymentGatewaySession::STATUS_FAILED,
                ])
                ->lockForUpdate()
                ->first();

            if ($existingLocked) {
                return $existingLocked;
            }

            $sessionSeed = $this->sessionSeed($idempotencyKey, $provider->provider(), $payable);
            $allocation = $this->allocator->allocate(
                $member,
                (string) config('services.btn.institution_code', '6663'),
            );

            return PaymentGatewaySession::create([
                'cooperative_id' => $member->cooperative_id,
                'payment_method_id' => $paymentMethod->id,
                'member_id' => $member instanceof Member ? $member->id : null,
                'user_id' => $member instanceof Member ? $member->user_id : $member->id,
                'provider' => $provider->provider(),
                'channel' => $provider->channel(),
                'va_strategy' => $allocation['va_strategy'],
                'customer_no' => $allocation['customer_no'],
                'partner_service_id' => $allocation['partner_service_id'],
                'payable_type' => $payable->getMorphClass(),
                'payable_id' => $payable->getKey(),
                'external_order_id' => $allocation['virtual_account_no'],
                'external_trx_id' => $this->stableTransactionId($sessionSeed),
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => 'IDR',
                'status' => PaymentGatewaySession::STATUS_INITIATING,
            ]);
        });

        if ($session->isPending()) {
            return $session;
        }

        $session->increment('attempt_count');
        $session->forceFill([
            'status' => PaymentGatewaySession::STATUS_INITIATING,
            'create_external_id' => BtnExternalId::generate(BtnExternalId::PREFIX_CREATE),
            'last_attempted_at' => now(),
            'failure_code' => null,
            'failure_message' => null,
        ])->save();

        $metadata['va_allocation'] = [
            'partner_service_id' => (string) $session->partner_service_id,
            'customer_no' => (string) $session->customer_no,
            'virtual_account_no' => (string) $session->external_order_id,
            'va_strategy' => (string) $session->va_strategy,
        ];
        $metadata['trx_id'] = (string) $session->external_trx_id;
        $metadata['external_id'] = (string) $session->create_external_id;

        $result = $provider->initiate(
            paymentMethod: $paymentMethod,
            member: $member,
            payable: $payable,
            amount: Money::formatBtnAmount($amount),
            description: $resolvedDescription,
            metadata: $metadata,
        );

        if (! ($result['success'] ?? false) && $session->attempt_count > 1) {
            $result = $this->adoptExistingVirtualAccount($provider, $session, $result);
        }

        return DB::transaction(function () use ($session, $result): PaymentGatewaySession {
            $locked = PaymentGatewaySession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! ($result['success'] ?? false)) {
                $locked->update([
                    'status' => PaymentGatewaySession::STATUS_FAILED,
                    'provider_status' => isset($result['status']) ? (string) $result['status'] : null,
                    'failure_code' => isset($result['status']) ? (string) $result['status'] : 'provider_error',
                    'failure_message' => $result['error'] ?? 'Gagal membuat instruksi pembayaran otomatis.',
                    'request_payload' => $this->preserveInternalPayload($locked->request_payload, $result['request_payload'] ?? null),
                    'response_payload' => $result['raw_response'] ?? null,
                ]);

                return $locked->fresh();
            }

            $locked->update([
                'status' => PaymentGatewaySession::STATUS_PENDING,
                'provider_status' => isset($result['status']) ? (string) $result['status'] : 'success',
                'external_order_id' => $result['external_order_id'] ?? $locked->external_order_id,
                'external_trx_id' => $result['external_trx_id'] ?? $locked->external_trx_id,
                'request_payload' => $this->preserveInternalPayload($locked->request_payload, $result['request_payload'] ?? null),
                'response_payload' => $result['raw_response'] ?? null,
                'expired_at' => ! empty($result['expired_at']) ? Carbon::parse($result['expired_at']) : null,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return array{
     *     mode: string,
     *     provider: string,
     *     channel: string,
     *     session_id: int,
     *     virtual_account_no: string|null,
     *     amount: float,
     *     expired_at: string|null,
     *     status: string,
     *     va_strategy: string|null,
     *     is_primary_va: bool
     * }
     */
    public function toPaymentPayload(PaymentGatewaySession $session): array
    {
        return [
            'mode' => PaymentMode::Automatic->value,
            'provider' => $session->provider,
            'channel' => $session->channel,
            'session_id' => $session->id,
            'virtual_account_no' => $session->external_order_id,
            'amount' => (float) $session->amount,
            'expired_at' => $session->expired_at?->toIso8601String(),
            'status' => $session->status,
            'va_strategy' => $session->va_strategy,
            'is_primary_va' => $session->va_strategy === VirtualAccountNumberGenerator::STRATEGY_PRIMARY,
        ];
    }

    /**
     * Mark a pending session as expired once its VA has passed expired_at (plus grace).
     * BTN never notifies expiry, so the local expiry mirrors the expiredDate sent on create/update.
     */
    public function expireIfPastDue(PaymentGatewaySession $session): PaymentGatewaySession
    {
        $session = DB::transaction(function () use ($session): PaymentGatewaySession {
            /** @var PaymentGatewaySession $locked */
            $locked = PaymentGatewaySession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPending() && $locked->hasPassedExpiry($this->expiryGraceSeconds())) {
                $locked->update([
                    'status' => PaymentGatewaySession::STATUS_EXPIRED,
                    'provider_status' => 'expired',
                    'idempotency_key' => null,
                ]);
            }

            return $locked->fresh();
        });

        if ($session->status === PaymentGatewaySession::STATUS_EXPIRED) {
            app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession(
                $session,
                'Virtual Account kedaluwarsa sebelum dibayar.',
            );
        }

        return $session;
    }

    public function expiryGraceSeconds(): int
    {
        return max(0, (int) config('services.btn.va_expiry_grace_seconds', 60));
    }

    public function updateVirtualAccount(
        PaymentGatewaySession $session,
        float|int|string|null $amount = null,
        ?Carbon $expiresAt = null,
    ): PaymentGatewaySession {
        $resolvedAmount = Money::formatBtnAmount($amount ?? $session->amount);

        if ($expiresAt && $expiresAt->isPast()) {
            throw new RuntimeException('Tanggal kedaluwarsa Virtual Account harus di masa depan.');
        }

        if ($expiresAt && $session->expired_at && ! $expiresAt->isAfter($session->expired_at)) {
            throw new RuntimeException('Tanggal kedaluwarsa baru harus lebih panjang dari sebelumnya.');
        }

        $amountChanged = ! Money::amountsMatch($session->amount, $resolvedAmount);
        $expiryChanged = $expiresAt !== null
            && ! $session->expired_at?->equalTo($expiresAt);

        if (! $amountChanged && ! $expiryChanged) {
            return $session;
        }

        $session = DB::transaction(function () use ($session): PaymentGatewaySession {
            $locked = PaymentGatewaySession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw new RuntimeException('Hanya Virtual Account berstatus pending yang dapat diperbarui.');
            }

            $locked->increment('attempt_count');
            $locked->forceFill([
                'last_attempted_at' => now(),
                'failure_code' => null,
                'failure_message' => null,
            ])->save();

            return $locked->fresh(['member', 'paymentMethod']);
        });

        $provider = $this->resolveProvider($session->paymentMethod);
        $targetExpiry = $expiresAt?->toIso8601String() ?? '';
        $externalId = BtnExternalId::generate(BtnExternalId::PREFIX_UPDATE);
        $result = $provider->update($session, $resolvedAmount, $expiresAt, $externalId);

        return DB::transaction(function () use ($session, $result, $resolvedAmount): PaymentGatewaySession {
            $locked = PaymentGatewaySession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw new RuntimeException('Status Virtual Account berubah saat proses pembaruan.');
            }

            if (! ($result['success'] ?? false)) {
                $locked->update([
                    'failure_code' => isset($result['status']) ? (string) $result['status'] : 'update_failed',
                    'failure_message' => $result['error'] ?? 'Gagal memperbarui Virtual Account BTN.',
                ]);

                throw new RuntimeException($locked->failure_message);
            }

            $locked->update([
                'amount' => $resolvedAmount,
                'external_order_id' => $result['external_order_id'] ?? $locked->external_order_id,
                'external_trx_id' => $result['external_trx_id'] ?? $locked->external_trx_id,
                'expired_at' => ! empty($result['expired_at']) ? Carbon::parse($result['expired_at']) : null,
                'request_payload' => $this->preserveInternalPayload(
                    $locked->request_payload,
                    $result['request_payload'] ?? $locked->request_payload,
                ),
                'response_payload' => $result['raw_response'] ?? $locked->response_payload,
                'provider_status' => 'updated',
                'failure_code' => null,
                'failure_message' => null,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Keep app-internal keys (not sent to the provider) when the provider request payload is replaced.
     *
     * @param  array<string, mixed>|null  $currentPayload
     * @param  array<string, mixed>|null  $providerPayload
     * @return array<string, mixed>|null
     */
    private function preserveInternalPayload(?array $currentPayload, ?array $providerPayload): ?array
    {
        $siblingIds = data_get($currentPayload, 'sibling_payable_ids');

        if (! is_array($siblingIds) || $siblingIds === []) {
            return $providerPayload;
        }

        return array_merge($providerPayload ?? [], ['sibling_payable_ids' => $siblingIds]);
    }

    /**
     * VA hanya dibuat untuk transaksi yang masih menunggu pembayaran (bukan yang sudah dibatalkan karena
     * VA sebelumnya kedaluwarsa, ditolak, atau dikonfirmasi admin).
     */
    private function assertPayableAwaitingPayment(Model $payable): void
    {
        $status = $this->payableStatus($payable);

        if ($status !== null && $status !== 'pending') {
            throw new RuntimeException("Transaksi tidak lagi menunggu pembayaran (status: {$status}). Silakan buat transaksi baru.");
        }
    }

    public function isPayableAwaitingPayment(?Model $payable): bool
    {
        return $payable !== null && $this->payableStatus($payable) === 'pending';
    }

    /**
     * Status terkini transaksi bisnis langsung dari database.
     */
    public function payableStatus(Model $payable): ?string
    {
        $statusColumn = match (true) {
            $payable instanceof SavingTransaction, $payable instanceof ProgramTransaction => 'confirmation_status',
            default => 'status',
        };

        return $payable->newQuery()->whereKey($payable->getKey())->value($statusColumn);
    }

    private function idempotencyKey(string $provider, Model $payable): string
    {
        return $provider.':'.$payable->getMorphClass().':'.$payable->getKey();
    }

    /**
     * Seed for per-session identifiers. A payable whose earlier session expired gets a new
     * generation so its trxId never collides with the previous VA; the first session keeps the original seed.
     */
    private function sessionSeed(string $idempotencyKey, string $provider, Model $payable): string
    {
        $generation = PaymentGatewaySession::withTrashed()
            ->where('provider', $provider)
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey())
            ->count();

        return $generation === 0 ? $idempotencyKey : $idempotencyKey.'#'.$generation;
    }

    /**
     * BTN trxId maksimal 19 karakter: "TRX" + 16 hex.
     */
    private function stableTransactionId(string $idempotencyKey): string
    {
        return 'TRX'.strtoupper(substr(hash('sha256', $idempotencyKey), 0, 16));
    }

    /**
     * A retried create can fail because an earlier attempt already created the VA at BTN
     * (e.g. the response timed out). Confirm via inquiry and adopt that VA when trxId and amount match.
     *
     * @param  array<string, mixed>  $failedResult
     * @return array<string, mixed>
     */
    private function adoptExistingVirtualAccount(
        PaymentGatewayProvider $provider,
        PaymentGatewaySession $session,
        array $failedResult,
    ): array {
        $inquiry = $provider->inquire($session);
        $vaData = (array) ($inquiry['data'] ?? []);

        $isSameVirtualAccount = ($inquiry['success'] ?? false)
            && ($inquiry['status'] ?? '') === 'active'
            && (string) data_get($vaData, 'trxId') === (string) $session->external_trx_id
            && Money::amountsMatch($session->amount, data_get($vaData, 'totalAmount.value'));

        if (! $isSameVirtualAccount) {
            return $failedResult;
        }

        $expiredDate = trim((string) data_get($vaData, 'expiredDate', ''));

        return [
            'success' => true,
            'status' => 'recovered',
            'external_order_id' => (string) $session->external_order_id,
            'external_trx_id' => (string) $session->external_trx_id,
            'expired_at' => $expiredDate !== '' ? $expiredDate : null,
            'raw_response' => $inquiry['response'] ?? null,
            'request_payload' => $failedResult['request_payload'] ?? null,
        ];
    }

    /**
     * @return array{trx_prefix: string, payment: string, payment_code: string, description: string, additional_info: array<string, mixed>}
     */
    private function buildMetadata(Model $payable): array
    {
        return match (true) {
            $payable instanceof SavingTransaction => [
                'trx_prefix' => 'SAV'.$payable->id,
                'payment' => 'SIMPANAN',
                'payment_code' => '001',
                'description' => $payable->description ?: 'Pembayaran simpanan '.$payable->reference_number,
                'additional_info' => [
                    'reference_number' => $payable->reference_number,
                ],
            ],
            $payable instanceof LoanPayment => [
                'trx_prefix' => 'LN'.$payable->id,
                'payment' => 'PINJAMAN',
                'payment_code' => '002',
                'description' => 'Pembayaran cicilan '.$payable->reference_number,
                'additional_info' => [
                    'reference_number' => $payable->reference_number,
                ],
            ],
            $payable instanceof Order => [
                'trx_prefix' => 'ORD'.$payable->id,
                'payment' => 'ORDER',
                'payment_code' => '003',
                'description' => 'Pembayaran order '.$payable->order_number,
                'additional_info' => [
                    'order_number' => $payable->order_number,
                ],
            ],
            $payable instanceof ProgramTransaction => [
                'trx_prefix' => 'PRG'.$payable->id,
                'payment' => 'PROGRAM',
                'payment_code' => '004',
                'description' => $payable->description ?: 'Pembayaran tabungan program '.$payable->reference_number,
                'additional_info' => [
                    'reference_number' => $payable->reference_number,
                ],
            ],
            default => throw new RuntimeException('Jenis transaksi tidak didukung untuk pembayaran gateway.'),
        };
    }
}
