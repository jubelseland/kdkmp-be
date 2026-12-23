<?php

namespace App\Services\PaymentGateway;

use App\Helpers\Money;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use App\Services\SavingTransactionSettlementService;
use App\Services\Settlement\LoanPaymentSettlementService;
use App\Services\Settlement\OrderPaymentSettlementService;
use App\Services\Settlement\ProgramTransactionSettlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PaymentGatewayProcessor
{
    public function __construct(
        protected SavingTransactionSettlementService $savingSettlement,
        protected LoanPaymentSettlementService $loanSettlement,
        protected OrderPaymentSettlementService $orderSettlement,
        protected ProgramTransactionSettlementService $programSettlement,
    ) {}

    /**
     * Settle a paid gateway session. Idempotent.
     *
     * $allowEndedSession: izinkan settle session expired/failed (pembayaran yang callback-nya terlambat)
     * selama transaksinya masih pending.
     *
     * @param  array<string, mixed>  $callbackData
     * @return array{success: bool, error?: string, already_paid?: bool}
     */
    public function processPaidSession(
        PaymentGatewaySession $session,
        string|int $paidAmount,
        array $callbackData = [],
        bool $allowEndedSession = false,
    ): array {
        try {
            return DB::transaction(function () use ($session, $paidAmount, $callbackData, $allowEndedSession): array {
                /** @var PaymentGatewaySession $locked */
                $locked = PaymentGatewaySession::query()
                    ->whereKey($session->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->isPaid()) {
                    return ['success' => true, 'already_paid' => true];
                }

                $isEndedSession = in_array($locked->status, [
                    PaymentGatewaySession::STATUS_EXPIRED,
                    PaymentGatewaySession::STATUS_FAILED,
                ], true);

                if (! $locked->isPending() && ! ($allowEndedSession && $isEndedSession)) {
                    return [
                        'success' => false,
                        'error' => "Session status tidak valid untuk settlement: {$locked->status}",
                    ];
                }

                if (! Money::amountsMatch($locked->amount, $paidAmount)) {
                    Log::warning('PaymentGatewayProcessor - Amount mismatch', [
                        'session_id' => $locked->id,
                    ]);

                    return ['success' => false, 'error' => 'Nominal pembayaran tidak sesuai.'];
                }

                $payable = $locked->payable;

                if (! $payable) {
                    return ['success' => false, 'error' => 'Transaksi terkait session tidak ditemukan.'];
                }

                $this->settlePayable($payable, $locked);

                $paymentRequestId = data_get($callbackData, 'paymentRequestId');

                $locked->update([
                    'status' => PaymentGatewaySession::STATUS_PAID,
                    'provider_status' => $isEndedSession ? 'paid_after_expiry' : $locked->provider_status,
                    'paid_at' => now(),
                    'idempotency_key' => null,
                    'payment_request_id' => is_string($paymentRequestId) && $paymentRequestId !== ''
                        ? $paymentRequestId
                        : $locked->payment_request_id,
                    'callback_payload' => $callbackData ?: $locked->callback_payload,
                ]);

                return ['success' => true];
            });
        } catch (\Throwable $e) {
            Log::error('PaymentGatewayProcessor - Settlement failed', [
                'session_id' => $session->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Attempt to settle via provider inquiry (polling fallback), then expire locally once the VA has passed expired_at.
     *
     * @return array{success: bool, status: string, session: PaymentGatewaySession, error?: string}
     */
    public function inquireAndSettle(PaymentGatewaySession $session): array
    {
        if ($session->isPaid()) {
            return [
                'success' => true,
                'status' => PaymentGatewaySession::STATUS_PAID,
                'session' => $session,
            ];
        }

        if (! $session->isPending()) {
            return [
                'success' => true,
                'status' => $session->status,
                'session' => $session,
            ];
        }

        $gatewayService = app(PaymentGatewayService::class);
        $minIntervalSeconds = max(0, (int) config('services.btn.inquiry_min_interval_seconds', 30));
        $recentlyInquired = $session->last_inquired_at !== null
            && $session->last_inquired_at->copy()->addSeconds($minIntervalSeconds)->isFuture();

        $result = $recentlyInquired
            ? ['success' => true, 'status' => $session->status, 'session' => $session]
            : $this->inquireProvider($session, $gatewayService);
        $current = $result['session'];

        if ($current->isPending() && $current->hasPassedExpiry($gatewayService->expiryGraceSeconds())) {
            $expired = $gatewayService->expireIfPastDue($current);

            return [
                'success' => true,
                'status' => $expired->status,
                'session' => $expired,
            ];
        }

        return $result;
    }

    /**
     * @return array{success: bool, status: string, session: PaymentGatewaySession, error?: string|null}
     */
    private function inquireProvider(PaymentGatewaySession $session, PaymentGatewayService $gatewayService): array
    {
        $provider = $gatewayService->resolveProvider($session->paymentMethod);
        $session->forceFill(['last_inquired_at' => now()])->save();
        $inquiry = $provider->inquire($session);

        if (! ($inquiry['success'] ?? false)) {
            return [
                'success' => false,
                'status' => $session->status,
                'session' => $session->fresh(),
                'error' => $inquiry['error'] ?? 'Inquiry gagal',
            ];
        }

        if (($inquiry['status'] ?? '') === 'paid') {
            if (! (bool) config('services.btn.inquiry_settlement_enabled', false)) {
                return [
                    'success' => false,
                    'status' => $session->status,
                    'session' => $session->fresh(),
                    'error' => 'Settlement melalui inquiry BTN belum diaktifkan.',
                ];
            }
            $inquiryTrxId = trim((string) data_get($inquiry, 'data.trxId', ''));

            if ($inquiryTrxId !== '' && $inquiryTrxId !== (string) $session->external_trx_id) {
                Log::warning('PaymentGatewayProcessor - Inquiry trxId mismatch', ['session_id' => $session->id]);

                return [
                    'success' => false,
                    'status' => $session->status,
                    'session' => $session->fresh(),
                    'error' => 'trxId pada inquiry BTN tidak sesuai dengan session.',
                ];
            }

            [$paidAmount, $currency] = $this->resolveInquiryPaidAmount($inquiry, $session);

            if (strtoupper($currency) !== 'IDR') {
                return [
                    'success' => false,
                    'status' => $session->status,
                    'session' => $session->fresh(),
                    'error' => 'Inquiry BTN tidak menyertakan mata uang yang valid.',
                ];
            }

            $result = $this->processPaidSession($session, $paidAmount, $inquiry['response'] ?? []);

            return [
                'success' => $result['success'],
                'status' => $result['success'] ? PaymentGatewaySession::STATUS_PAID : $session->status,
                'session' => $session->fresh(),
                'error' => $result['error'] ?? null,
            ];
        }

        if (($inquiry['status'] ?? '') === 'not_found') {
            // Tidak langsung expire: VA baru bisa belum terbaca di BTN. Expiry lokal hanya mengikuti expired_at.
            $session->forceFill(['provider_status' => 'not_found'])->save();

            return [
                'success' => true,
                'status' => $session->status,
                'session' => $session->fresh(),
            ];
        }

        return [
            'success' => true,
            'status' => $session->status,
            'session' => $session->fresh(),
        ];
    }

    /**
     * Inquiry VA BTN mengembalikan totalAmount (bukan paidAmount); VA bertipe fixed sehingga nominal bayar = tagihan.
     *
     * @param  array<string, mixed>  $inquiry
     * @return array{0: string, 1: string}
     */
    private function resolveInquiryPaidAmount(array $inquiry, PaymentGatewaySession $session): array
    {
        foreach (['data.paidAmount', 'data.totalAmount'] as $path) {
            $value = data_get($inquiry, $path.'.value');

            if (is_string($value) && trim($value) !== '' && (float) $value > 0) {
                return [trim($value), (string) data_get($inquiry, $path.'.currency', 'IDR')];
            }
        }

        return [Money::formatBtnAmount($session->amount), (string) $session->currency];
    }

    private function settlePayable(mixed $payable, PaymentGatewaySession $session): void
    {
        match (true) {
            $payable instanceof SavingTransaction => $this->settleSavingTransaction($payable, $session),
            $payable instanceof LoanPayment => $this->loanSettlement->confirm($payable),
            $payable instanceof Order => $this->settleOrder($payable, $session),
            $payable instanceof ProgramTransaction => $this->programSettlement->approve($payable),
            default => throw new RuntimeException('Jenis payable tidak didukung untuk settlement gateway.'),
        };
    }

    /**
     * Satu VA checkout bisa mencakup beberapa pesanan. Bila salah satunya sudah dibatalkan,
     * settlement gagal seluruhnya supaya selisih uang tidak hilang diam-diam.
     */
    private function settleOrder(Order $order, PaymentGatewaySession $session): void
    {
        $this->orderSettlement->confirmPayment($order);

        $siblingIds = (array) data_get($session->request_payload, 'sibling_payable_ids', []);

        Order::query()
            ->whereKey($siblingIds)
            ->get()
            ->each(fn (Order $sibling) => $this->orderSettlement->confirmPayment($sibling));
    }

    private function settleSavingTransaction(SavingTransaction $transaction, PaymentGatewaySession $session): void
    {
        $this->savingSettlement->settle($transaction);

        $siblingIds = data_get($session->request_payload, 'sibling_payable_ids', []);

        if (! is_array($siblingIds) || $siblingIds === []) {
            return;
        }

        $siblings = SavingTransaction::query()
            ->whereIn('id', $siblingIds)
            ->where('confirmation_status', 'pending')
            ->get();

        foreach ($siblings as $sibling) {
            $this->savingSettlement->settle($sibling);
        }
    }
}
