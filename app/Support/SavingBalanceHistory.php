<?php

namespace App\Support;

use App\Models\SavingTransaction;
use Illuminate\Support\Collection;

/**
 * Saldo rekening pada masa lalu, dihitung mundur dari saldo sekarang:
 * transaksi terkonfirmasi sesudah suatu tanggal dibatalkan pengaruhnya.
 */
class SavingBalanceHistory
{
    /**
     * Transaksi terkonfirmasi sesudah tanggal tertentu, dikelompokkan per rekening.
     *
     * @return Collection<int, Collection<int, SavingTransaction>>
     */
    public static function transactionsAfter(int $cooperativeId, string $date): Collection
    {
        return SavingTransaction::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('confirmation_status', 'confirmed')
            ->where('transaction_date', '>', $date)
            ->get(['saving_account_id', 'transaction_type', 'amount', 'transaction_date'])
            ->groupBy('saving_account_id');
    }

    /**
     * Saldo pada akhir hari $date.
     *
     * @param  Collection<int, SavingTransaction>  $transactions
     */
    public static function balanceAt(float $currentBalance, Collection $transactions, string $date): float
    {
        $changeAfter = $transactions
            ->filter(fn (SavingTransaction $transaction): bool => $transaction->transaction_date->toDateString() > $date)
            ->sum(fn (SavingTransaction $transaction): float => $transaction->transaction_type === 'penarikan'
                ? -(float) $transaction->amount
                : (float) $transaction->amount);

        return max(0.0, $currentBalance - $changeAfter);
    }
}
