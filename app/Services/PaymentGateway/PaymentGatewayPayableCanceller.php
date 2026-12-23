<?php

namespace App\Services\PaymentGateway;

use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use App\Services\OrderCheckoutService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kompensasi saat upaya pembayaran gateway berakhir tanpa dibayar (expired/failed):
 * transaksi bisnis yang masih pending dibatalkan dan reservasinya dilepas
 * (stok order dikembalikan, tagihan simpanan/program bisa dibayar ulang).
 */
class PaymentGatewayPayableCanceller
{
    public function __construct(
        protected OrderCheckoutService $orderCheckoutService,
    ) {}

    /**
     * @return bool true jika payable dibatalkan
     */
    public function cancelForEndedSession(PaymentGatewaySession $session, string $reason): bool
    {
        if (! in_array($session->status, [PaymentGatewaySession::STATUS_EXPIRED, PaymentGatewaySession::STATUS_FAILED], true)) {
            return false;
        }

        if ($this->hasOtherLiveSession($session)) {
            return false;
        }

        $payable = $session->payable;

        if (! $payable) {
            return false;
        }

        $cancelled = match (true) {
            $payable instanceof Order => $this->cancelOrders($payable, $session, $reason),
            $payable instanceof SavingTransaction => $this->cancelSavingTransactions($payable, $session, $reason),
            $payable instanceof ProgramTransaction => $this->cancelPending($payable, 'confirmation_status', ['rejection_reason' => $reason]),
            $payable instanceof LoanPayment => $this->cancelPending($payable, 'status', ['notes' => $reason]),
            default => false,
        };

        if ($cancelled) {
            Log::info('PaymentGatewayPayableCanceller - Payable cancelled', [
                'session_id' => $session->id,
                'payable_type' => $session->payable_type,
                'payable_id' => $session->payable_id,
                'session_status' => $session->status,
            ]);
        }

        return $cancelled;
    }

    private function hasOtherLiveSession(PaymentGatewaySession $session): bool
    {
        return PaymentGatewaySession::query()
            ->where('payable_type', $session->payable_type)
            ->where('payable_id', $session->payable_id)
            ->whereKeyNot($session->id)
            ->whereIn('status', [
                PaymentGatewaySession::STATUS_INITIATING,
                PaymentGatewaySession::STATUS_PENDING,
                PaymentGatewaySession::STATUS_PAID,
            ])
            ->exists();
    }

    /**
     * Batalkan setiap pesanan yang masih pending dalam satu checkout, apa pun status pesanan pertama.
     */
    private function cancelOrders(Order $order, PaymentGatewaySession $session, string $reason): bool
    {
        $siblingIds = (array) data_get($session->request_payload, 'sibling_payable_ids', []);
        $cancelledCount = 0;

        collect([$order])
            ->concat($siblingIds === [] ? [] : Order::query()->whereKey($siblingIds)->get())
            ->where('status', 'pending')
            ->each(function (Order $pending) use ($reason, &$cancelledCount): void {
                $this->orderCheckoutService->compensateFailedCheckout($pending, $reason);

                $cancelledCount += Order::query()->whereKey($pending->id)->where('status', 'cancelled')
                    ->update(['gateway_cancelled_at' => now()]);
            });

        return $cancelledCount > 0;
    }

    private function cancelSavingTransactions(SavingTransaction $transaction, PaymentGatewaySession $session, string $reason): bool
    {
        $siblingIds = data_get($session->request_payload, 'sibling_payable_ids', []);
        $transactionIds = array_values(array_unique([
            $transaction->id,
            ...(is_array($siblingIds) ? array_map('intval', $siblingIds) : []),
        ]));

        return DB::transaction(function () use ($transactionIds, $reason): bool {
            $cancelledCount = 0;

            SavingTransaction::query()
                ->whereKey($transactionIds)
                ->where('confirmation_status', 'pending')
                ->lockForUpdate()
                ->get()
                ->each(function (SavingTransaction $pending) use ($reason, &$cancelledCount): void {
                    $pending->update([
                        'confirmation_status' => 'cancelled',
                        'rejection_reason' => $reason,
                        'gateway_cancelled_at' => now(),
                    ]);
                    $cancelledCount++;
                });

            return $cancelledCount > 0;
        });
    }

    /**
     * @param  array<string, string>  $reasonAttributes
     */
    private function cancelPending(LoanPayment|ProgramTransaction $payable, string $statusColumn, array $reasonAttributes): bool
    {
        return DB::transaction(function () use ($payable, $statusColumn, $reasonAttributes): bool {
            $locked = $payable->newQuery()->whereKey($payable->getKey())->lockForUpdate()->first();

            if (! $locked || $locked->{$statusColumn} !== 'pending') {
                return false;
            }

            $locked->update([$statusColumn => 'cancelled', 'gateway_cancelled_at' => now(), ...$reasonAttributes]);

            return true;
        });
    }
}
