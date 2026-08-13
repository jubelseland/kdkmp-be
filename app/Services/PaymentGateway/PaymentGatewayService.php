<?php

namespace App\Services\PaymentGateway;

use App\Contracts\PaymentGatewayProvider;
use App\Enums\PaymentMode;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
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
        Member $member,
        float $amount,
        ?string $description = null,
    ): PaymentGatewaySession {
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
            ->pending()
            ->first();

        if ($existing) {
            return $existing;
        }

        $metadata = $this->buildMetadata($payable);
        $resolvedDescription = $description ?? $metadata['description'];

        return DB::transaction(function () use (
            $paymentMethod,
            $payable,
            $member,
            $amount,
            $provider,
            $idempotencyKey,
            $metadata,
            $resolvedDescription,
        ): PaymentGatewaySession {
            Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $existingLocked = PaymentGatewaySession::query()
                ->where('idempotency_key', $idempotencyKey)
                ->pending()
                ->lockForUpdate()
                ->first();

            if ($existingLocked) {
                return $existingLocked;
            }

            $allocation = $this->allocator->allocate(
                $member,
                (string) config('services.btn.institution_code', '6436'),
            );

            $metadata['va_allocation'] = $allocation;

            $result = $provider->initiate(
                paymentMethod: $paymentMethod,
                member: $member,
                payable: $payable,
                amount: $amount,
                description: $resolvedDescription,
                metadata: $metadata,
            );

            if (! ($result['success'] ?? false)) {
                throw new RuntimeException($result['error'] ?? 'Gagal membuat instruksi pembayaran otomatis.');
            }

            $expiredAt = null;
            if (! empty($result['expired_at'])) {
                $expiredAt = Carbon::parse($result['expired_at']);
            }

            return PaymentGatewaySession::create([
                'cooperative_id' => $member->cooperative_id,
                'payment_method_id' => $paymentMethod->id,
                'member_id' => $member->id,
                'provider' => $provider->provider(),
                'channel' => $provider->channel(),
                'va_strategy' => $result['va_strategy'] ?? $allocation['va_strategy'],
                'customer_no' => $result['customer_no'] ?? $allocation['customer_no'],
                'partner_service_id' => $result['partner_service_id'] ?? $allocation['partner_service_id'],
                'payable_type' => $payable->getMorphClass(),
                'payable_id' => $payable->getKey(),
                'external_order_id' => $result['external_order_id'] ?? null,
                'external_trx_id' => $result['external_trx_id'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => 'IDR',
                'status' => PaymentGatewaySession::STATUS_PENDING,
                'request_payload' => $result['request_payload'] ?? null,
                'response_payload' => $result['raw_response'] ?? null,
                'expired_at' => $expiredAt,
            ]);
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

    private function idempotencyKey(string $provider, Model $payable): string
    {
        return $provider.':'.$payable->getMorphClass().':'.$payable->getKey();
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
