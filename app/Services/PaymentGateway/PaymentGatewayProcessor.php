<?php

namespace App\Services\PaymentGateway;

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
     * @param  array<string, mixed>  $callbackData
     * @return array{success: bool, error?: string, already_paid?: bool}
     */
    public function processPaidSession(PaymentGatewaySession $session, float $paidAmount, array $callbackData = []): array
    {
        try {
            return DB::transaction(function () use ($session, $paidAmount, $callbackData): array {
                /** @var PaymentGatewaySession $locked */
                $locked = PaymentGatewaySession::query()
                    ->whereKey($session->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->isPaid()) {
                    return ['success' => true, 'already_paid' => true];
                }

                if (! $locked->isPending()) {
                    return [
                        'success' => false,
                        'error' => "Session status tidak valid untuk settlement: {$locked->status}",
                    ];
                }

                $amountDiff = abs((float) $locked->amount - $paidAmount);
                if ($amountDiff > 1) {
                    Log::warning('PaymentGatewayProcessor - Amount mismatch', [
                        'session_id' => $locked->id,
                        'expected' => $locked->amount,
                        'paid' => $paidAmount,
                        'diff' => $amountDiff,
                    ]);
                }

                $payable = $locked->payable;

                if (! $payable) {
                    return ['success' => false, 'error' => 'Transaksi terkait session tidak ditemukan.'];
                }

                $this->settlePayable($payable, $locked);

                $paymentRequestId = data_get($callbackData, 'paymentRequestId');

                $locked->update([
                    'status' => PaymentGatewaySession::STATUS_PAID,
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
     * Attempt to settle via provider inquiry (polling fallback).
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

        $provider = app(PaymentGatewayService::class)->resolveProvider($session->paymentMethod);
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
            $paidAmount = (float) data_get($inquiry, 'data.paidAmount.value', $session->amount);
            $result = $this->processPaidSession($session, $paidAmount, $inquiry['response'] ?? []);

            return [
                'success' => $result['success'],
                'status' => $result['success'] ? PaymentGatewaySession::STATUS_PAID : $session->status,
                'session' => $session->fresh(),
                'error' => $result['error'] ?? null,
            ];
        }

        if (($inquiry['status'] ?? '') === 'not_found') {
            return DB::transaction(function () use ($session): array {
                /** @var PaymentGatewaySession $locked */
                $locked = PaymentGatewaySession::query()
                    ->whereKey($session->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->isPending()) {
                    $locked->update([
                        'status' => PaymentGatewaySession::STATUS_EXPIRED,
                        'idempotency_key' => null,
                    ]);
                }

                return [
                    'success' => true,
                    'status' => $locked->fresh()->status,
                    'session' => $locked->fresh(),
                ];
            });
        }

        return [
            'success' => true,
            'status' => $session->status,
            'session' => $session->fresh(),
        ];
    }

    private function settlePayable(mixed $payable, PaymentGatewaySession $session): void
    {
        match (true) {
            $payable instanceof SavingTransaction => $this->settleSavingTransaction($payable, $session),
            $payable instanceof LoanPayment => $this->loanSettlement->confirm($payable),
            $payable instanceof Order => $this->orderSettlement->confirmPayment($payable),
            $payable instanceof ProgramTransaction => $this->programSettlement->approve($payable),
            default => throw new RuntimeException('Jenis payable tidak didukung untuk settlement gateway.'),
        };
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
