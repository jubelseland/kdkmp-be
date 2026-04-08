<?php

namespace App\Services;

use App\Models\CashLedger;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class CashLedgerService
{
    /**
     * Post a cash ledger row from a supported source model.
     * Idempotent by (cooperative_id, reference_type, reference_id).
     */
    public static function post(string $referenceType, Model $model): CashLedger
    {
        [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description] =
          self::mapToLedgerPayload($referenceType, $model);

        return CashLedger::updateOrCreate(
            [
                'cooperative_id' => $cooperativeId,
                'reference_type' => $referenceType,
                'reference_id' => $model->getKey(),
            ],
            [
                'reference_number' => $referenceNumber,
                'member_id' => $memberId,
                'payment_method_id' => $paymentMethodId,
                'transaction_date' => $transactionDate,
                'inflow' => $inflow,
                'outflow' => $outflow,
                'description' => $description,
                'status' => 'posted',
                'posted_by' => Auth::id(),
                'posted_at' => now(),
                'reversed_by' => null,
                'reversed_at' => null,
            ]
        );
    }

    /**
     * Mark an existing ledger row as reversed for the provided source.
     */
    public static function reverse(string $referenceType, Model $model): void
    {
        CashLedger::where([
            'cooperative_id' => self::getCooperativeId($model),
            'reference_type' => $referenceType,
            'reference_id' => $model->getKey(),
        ])->update([
            'status' => 'reversed',
            'reversed_by' => Auth::id(),
            'reversed_at' => now(),
        ]);
    }

    /**
     * Map known models to unified ledger payload.
     * Returns: [cooperativeId, referenceNumber, memberId, paymentMethodId, transactionDate, inflow, outflow, description]
     */
    protected static function mapToLedgerPayload(string $referenceType, Model $model): array
    {
        return match ($referenceType) {
            'order' => self::mapOrder($model),
            'loan' => self::mapLoan($model),
            'loan_payment' => self::mapLoanPayment($model),
            'saving_transaction' => self::mapSavingTransaction($model),
            'saving_withdrawal' => self::mapSavingWithdrawal($model),
            default => throw new \InvalidArgumentException("Unsupported reference type: {$referenceType}"),
        };
    }

    protected static function mapOrder(Order $order): array
    {
        $cooperativeId = (int) $order->cooperative_id;
        $referenceNumber = (string) $order->order_number;
        $memberId = $order->member_id;
        $paymentMethodId = $order->payment_method_id;
        $transactionDate = self::pickDate($order->completed_date, $order->confirmation_date, $order->order_date, now());
        $inflow = (float) $order->total_amount;
        $outflow = 0.0;
        $description = 'Order selesai';

        return [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description];
    }

    protected static function mapLoan(Loan $loan): array
    {
        $cooperativeId = (int) $loan->cooperative_id;
        $referenceNumber = (string) $loan->loan_number;
        $memberId = $loan->member_id;
        $paymentMethodId = null; // bisa diisi jika Anda menyimpan metode pencairan
        $transactionDate = self::pickDate($loan->disbursement_date, $loan->approval_date, $loan->application_date, now());
        $adminFee = (float) ($loan->admin_fee ?? 0);
        $provisionFee = (float) ($loan->provision_fee ?? 0);
        $otherFee = (float) ($loan->other_fee ?? 0);
        $amount = (float) ($loan->amount ?? 0);
        $totalFee = $adminFee + $provisionFee + $otherFee;
        $cashOut = max($amount - $totalFee, 0);
        $inflow = 0.0;
        $outflow = $cashOut;
        $description = $totalFee > 0
          ? ('Pencairan pinjaman, biaya admin '.number_format($adminFee, 0, ',', '.').
            ', provisi '.number_format($provisionFee, 0, ',', '.').
            ', lain-lain '.number_format($otherFee, 0, ',', '.'))
          : 'Pencairan pinjaman';

        return [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description];
    }

    protected static function mapLoanPayment(LoanPayment $payment): array
    {
        $cooperativeId = (int) $payment->cooperative_id;
        $referenceNumber = (string) $payment->reference_number;
        $memberId = optional($payment->loan)->member_id;
        $paymentMethodId = $payment->payment_method_id;
        $transactionDate = self::pickDate($payment->payment_date, $payment->processed_at, now());
        $inflow = (float) $payment->amount;
        $outflow = 0.0;
        $principal = (float) ($payment->principal_payment ?? 0);
        $interest = (float) ($payment->interest_payment ?? 0);
        $late = (float) ($payment->late_fee_payment ?? 0);
        $description = trim('Angsuran: pokok '.self::fmt($principal).', bunga '.self::fmt($interest).($late > 0 ? (', denda '.self::fmt($late)) : ''));

        return [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description];
    }

    protected static function mapSavingTransaction(SavingTransaction $trx): array
    {
        $cooperativeId = (int) $trx->cooperative_id;
        $referenceNumber = (string) $trx->reference_number;
        $memberId = optional($trx->savingAccount)->member_id;
        $paymentMethodId = $trx->payment_method_id;
        $transactionDate = self::pickDate($trx->transaction_date, now());
        $type = strtolower((string) $trx->transaction_type);
        $amount = (float) $trx->amount;
        // Treat pokok/wajib/sukarela as cash inflow; penarikan handled by SavingWithdrawal
        $isCashIn = in_array($type, ['pokok', 'wajib', 'sukarela'], true);
        $inflow = $isCashIn ? $amount : 0.0;
        $outflow = 0.0;
        $prettyType = match ($type) {
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            'sukarela' => 'Simpanan Sukarela',
            'penarikan' => 'Penarikan',
            default => ucfirst($type),
        };
        $description = $isCashIn ? ('Setoran '.$prettyType) : 'Transaksi simpanan';

        return [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description];
    }

    protected static function mapSavingWithdrawal(SavingWithdrawal $wd): array
    {
        $cooperativeId = (int) $wd->cooperative_id;
        $referenceNumber = (string) ($wd->bank_reference_number ?? ('WD-'.$wd->getKey()));
        $memberId = $wd->member_id;
        $paymentMethodId = null; // bisa diisi berdasarkan metode pencairan jika tersedia
        $transactionDate = self::pickDate($wd->disbursement_date, $wd->approval_date, $wd->request_date, now());
        $inflow = 0.0;
        $outflow = (float) $wd->amount;
        $description = 'Penarikan simpanan';

        return [$cooperativeId, $referenceNumber, $memberId, $paymentMethodId, $transactionDate, $inflow, $outflow, $description];
    }

    protected static function pickDate(...$candidates): Carbon
    {
        foreach ($candidates as $dt) {
            if (! empty($dt)) {
                return Carbon::parse($dt);
            }
        }

        return now();
    }

    protected static function getCooperativeId(Model $model): int
    {
        // All source models include cooperative_id in this project
        return (int) data_get($model, 'cooperative_id');
    }

    protected static function fmt(float $value): string
    {
        return 'Rp '.number_format($value, 0, ',', '.');
    }
}
