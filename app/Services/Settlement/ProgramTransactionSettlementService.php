<?php

namespace App\Services\Settlement;

use App\Models\ProgramAccount;
use App\Models\ProgramTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProgramTransactionSettlementService
{
    public function approve(ProgramTransaction $transaction, ?int $processedById = null): ProgramTransaction
    {
        return DB::transaction(function () use ($transaction, $processedById): ProgramTransaction {
            $transaction->refresh();

            if ($transaction->confirmation_status === 'confirmed') {
                return $transaction;
            }

            /** @var ProgramAccount|null $account */
            $account = ProgramAccount::query()->whereKey($transaction->program_account_id)->lockForUpdate()->first();

            if (! $account) {
                throw new RuntimeException('Rekening tabungan program tidak ditemukan.');
            }

            $balanceBefore = $account->balance;

            $transaction->update([
                'confirmation_status' => 'confirmed',
                'processed_by' => $processedById,
                'balance_before' => $transaction->balance_before ?? $balanceBefore,
            ]);

            $newBalance = $this->applyAmountToAccount($account, $transaction);

            $transaction->update([
                'balance_after' => $newBalance,
            ]);

            if ($transaction->programObligation) {
                $transaction->programObligation->updatePaidAmount();
            }

            $account->refresh();

            if (
                $transaction->transaction_type === 'deposit'
                && $account->balance >= $account->target_amount
                && $account->status === 'saving'
            ) {
                $account->update(['status' => 'target_reached']);
            }

            return $transaction->fresh();
        });
    }

    private function applyAmountToAccount(ProgramAccount $account, ProgramTransaction $transaction): float
    {
        $amount = (float) $transaction->amount;

        switch ($transaction->transaction_type) {
            case 'deposit':
                $account->increment('balance', $amount);
                break;
            case 'withdrawal':
            case 'booking':
                $account->decrement('balance', $amount);
                break;
            case 'refund':
                $account->increment('balance', $amount);
                break;
        }

        $account->refresh();

        return (float) $account->balance;
    }
}
