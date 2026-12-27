<?php

namespace App\Services;

use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Support\InternalMarkers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SavingTransactionSettlementService
{
    public function settle(SavingTransaction $transaction, ?int $processedById = null): SavingTransaction
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($transaction, $processedById): SavingTransaction {
            $this->lockTransaction($transaction);

            if ($transaction->confirmation_status === 'confirmed') {
                return $transaction;
            }

            if ($transaction->confirmation_status !== 'pending' || $transaction->trashed()) {
                throw new \RuntimeException('Hanya transaksi dengan status Pending yang dapat dikonfirmasi.');
            }

            $savingAccount = SavingAccount::lockForUpdate()->find($transaction->saving_account_id);

            if (! $savingAccount) {
                throw new \RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            $balanceBefore = (float) $savingAccount->balance;

            $amount = (float) ($transaction->amount ?? 0);
            $type = (string) ($transaction->transaction_type ?? '');

            $balanceAfter = $balanceBefore;

            if (in_array($type, ['pokok', 'wajib', 'sukarela'], true)) {
                $balanceAfter = $balanceBefore + $amount;
            } elseif ($type === 'penarikan') {
                if ($savingAccount->savingType?->is_withdrawable === false) {
                    throw new \RuntimeException('Jenis simpanan ini tidak dapat ditarik.');
                }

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

        return DB::transaction(function () use ($transaction, $reason, $processedById): SavingTransaction {
            $this->lockTransaction($transaction);

            if ($transaction->confirmation_status !== 'pending') {
                throw new \RuntimeException('Hanya transaksi dengan status Pending yang dapat ditolak.');
            }

            $transaction->update([
                'confirmation_status' => 'rejected',
                'processed_by' => $processedById,
                'rejection_reason' => $reason,
            ]);

            return $transaction->refresh();
        });
    }

    /**
     * Id transaksi terkonfirmasi terakhir pada rekening; hanya transaksi ini yang boleh dibatalkan.
     */
    public function lastConfirmedTransactionId(int $savingAccountId): ?int
    {
        $id = SavingTransaction::query()
            ->where('saving_account_id', $savingAccountId)
            ->where('confirmation_status', 'confirmed')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function cancelLastConfirmed(SavingTransaction $transaction, string $reason, ?int $processedById = null): SavingTransaction
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($transaction, $reason, $processedById): SavingTransaction {
            $this->lockTransaction($transaction);

            if ($transaction->confirmation_status !== 'confirmed') {
                throw new \RuntimeException('Hanya transaksi yang sudah dikonfirmasi yang dapat dibatalkan.');
            }

            if ($transaction->transaction_type === 'jasa') {
                throw new \RuntimeException('Jasa simpanan tidak bisa dibatalkan per transaksi.');
            }

            if (InternalMarkers::isPaymentCounterpart($transaction->description)) {
                throw new \RuntimeException('Transaksi ini bagian dari pelunasan kredit, belanja dengan saldo simpanan, atau pembayaran penitip. Batalkan pelunasannya di Piutang Anggota, retur belanjanya, atau batalkan pembayarannya di Titipan Anggota.');
            }

            $savingAccount = SavingAccount::lockForUpdate()->find($transaction->saving_account_id);

            if (! $savingAccount) {
                throw new \RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            if ($this->lastConfirmedTransactionId($savingAccount->id) !== $transaction->id) {
                throw new \RuntimeException('Transaksi ini tidak bisa dibatalkan karena bukan transaksi terakhir pada rekening tersebut.');
            }

            $amount = (float) ($transaction->amount ?? 0);
            $type = (string) ($transaction->transaction_type ?? '');

            $isDeposit = in_array($type, ['pokok', 'wajib', 'sukarela'], true);
            $balance = (float) $savingAccount->balance;

            if ($isDeposit && $balance < $amount) {
                throw new \RuntimeException('Saldo tidak mencukupi untuk membatalkan setoran ini.');
            }

            $savingAccount->update([
                'balance' => match (true) {
                    $isDeposit => $balance - $amount,
                    $type === 'penarikan' => $balance + $amount,
                    default => $balance,
                },
                'total_deposits' => $savingAccount->total_deposits - ($isDeposit ? $amount : 0),
                'total_withdrawals' => $savingAccount->total_withdrawals - ($type === 'penarikan' ? $amount : 0),
            ]);

            // Cancel first so updatePaidAmount() excludes this transaction.
            $transaction->update([
                'confirmation_status' => 'cancelled',
                'processed_by' => $processedById,
                'rejection_reason' => $reason,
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

    /**
     * Kunci baris transaksi lalu muat ulang statusnya, supaya dua persetujuan bersamaan
     * tidak sama-sama mengubah saldo.
     */
    private function lockTransaction(SavingTransaction $transaction): void
    {
        $locked = SavingTransaction::query()->withTrashed()->lockForUpdate()->findOrFail($transaction->id);

        $transaction->setRawAttributes($locked->getAttributes(), true);
    }
}
