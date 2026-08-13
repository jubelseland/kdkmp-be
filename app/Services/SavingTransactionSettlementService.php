<?php

namespace App\Services;

use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SavingTransactionSettlementService
{
    public function settle(SavingTransaction $transaction, ?int $processedById = null): SavingTransaction
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($transaction, $processedById): SavingTransaction {
            $transaction->refresh();

            if ($transaction->confirmation_status === 'confirmed') {
                return $transaction;
            }

            $savingAccount = SavingAccount::lockForUpdate()->find($transaction->saving_account_id);

            if (! $savingAccount) {
                throw new \RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            $lastConfirmedTransaction = SavingTransaction::query()
                ->where('saving_account_id', $savingAccount->id)
                ->where('confirmation_status', 'confirmed')
                ->orderBy('updated_at', 'desc')
                ->first();

            $balanceBefore = $lastConfirmedTransaction
                ? (float) $lastConfirmedTransaction->balance_after
                : (float) ($savingAccount->balance ?? 0);

            $amount = (float) ($transaction->amount ?? 0);
            $type = (string) ($transaction->transaction_type ?? '');

            $balanceAfter = $balanceBefore;

            if (in_array($type, ['pokok', 'wajib', 'sukarela'], true)) {
                $balanceAfter = $balanceBefore + $amount;
            } elseif ($type === 'penarikan') {
                if ($balanceBefore < $amount) {
                    throw new \RuntimeException('Saldo tidak mencukupi untuk penarikan.');
                }

                $balanceAfter = $balanceBefore - $amount;
            }

            $savingAccount->update([
                'balance' => $balanceAfter,
                'total_deposits' => $savingAccount->total_deposits + (in_array($type, ['pokok', 'wajib', 'sukarela'], true) ? $amount : 0),
                'total_withdrawals' => $savingAccount->total_withdrawals + ($type === 'penarikan' ? $amount : 0),
            ]);

            // Confirm first so updatePaidAmount() includes this transaction.
            $transaction->update([
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'confirmation_status' => 'confirmed',
                'processed_by' => $processedById,
            ]);

            if ($transaction->saving_obligation_id) {
                $obligation = SavingObligation::find($transaction->saving_obligation_id);
                if ($obligation) {
                    $obligation->updatePaidAmount();
                    $obligation->refresh();

                    if ($obligation->remaining_amount <= 0) {
                        $obligation->update([
                            'status' => 'paid',
                            'paid_off_date' => now(),
                        ]);
                    }
                }
            }

            return $transaction->refresh();
        });
    }

    public function rejectPending(SavingTransaction $transaction, string $reason, ?int $processedById = null): SavingTransaction
    {
        $processedById ??= Auth::id();

        $transaction->refresh();

        if ($transaction->confirmation_status !== 'pending') {
            throw new \RuntimeException('Hanya transaksi dengan status Pending yang dapat ditolak.');
        }

        $transaction->update([
            'confirmation_status' => 'rejected',
            'processed_by' => $processedById,
            'rejection_reason' => $reason,
        ]);

        return $transaction->refresh();
    }

    public function cancelLastConfirmed(SavingTransaction $transaction, string $reason, ?int $processedById = null): SavingTransaction
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($transaction, $reason, $processedById): SavingTransaction {
            $transaction->refresh();

            if ($transaction->confirmation_status !== 'confirmed') {
                throw new \RuntimeException('Hanya transaksi yang sudah dikonfirmasi yang dapat dibatalkan.');
            }

            $savingAccount = SavingAccount::lockForUpdate()->find($transaction->saving_account_id);

            if (! $savingAccount) {
                throw new \RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            $lastConfirmedTransaction = SavingTransaction::query()
                ->where('saving_account_id', $savingAccount->id)
                ->where('confirmation_status', 'confirmed')
                ->orderBy('updated_at', 'desc')
                ->first();

            if (! $lastConfirmedTransaction || $lastConfirmedTransaction->id !== $transaction->id) {
                throw new \RuntimeException('Transaksi ini tidak bisa dibatalkan karena bukan transaksi terakhir pada rekening tersebut.');
            }

            $amount = (float) ($transaction->amount ?? 0);
            $type = (string) ($transaction->transaction_type ?? '');

            $balanceBefore = (float) ($transaction->balance_before ?? 0);
            $balanceAfter = (float) ($transaction->balance_after ?? $balanceBefore);

            $savingAccount->update([
                'balance' => $balanceBefore,
                'total_deposits' => $savingAccount->total_deposits - (in_array($type, ['pokok', 'wajib', 'sukarela'], true) ? $amount : 0),
                'total_withdrawals' => $savingAccount->total_withdrawals - ($type === 'penarikan' ? $amount : 0),
            ]);

            // Cancel first so updatePaidAmount() excludes this transaction.
            $transaction->update([
                'confirmation_status' => 'cancelled',
                'processed_by' => $processedById,
                'rejection_reason' => $reason,
                'balance_after' => $balanceAfter,
            ]);

            if ($transaction->saving_obligation_id) {
                $obligation = SavingObligation::find($transaction->saving_obligation_id);
                if ($obligation) {
                    $obligation->updatePaidAmount();
                    $obligation->refresh();

                    if ($obligation->remaining_amount > 0 && $obligation->status === 'paid') {
                        $obligation->update([
                            'status' => 'pending',
                            'paid_off_date' => null,
                        ]);
                    }
                }
            }

            return $transaction->refresh();
        });
    }
}
