<?php

namespace App\Observers;

use App\Models\SavingTransaction;
use App\Models\SavingObligation;
use App\Services\NotificationService;
use App\Services\CashLedgerService;

class SavingTransactionObserver
{
    /**
     * Handle the SavingTransaction "created" event.
     */
    public function created(SavingTransaction $savingTransaction): void
    {
        // Send notification to admin about new transaction
        NotificationService::notifyNewTransaction($savingTransaction);

        // If this is an obligation payment, send specific notification
        if ($savingTransaction->saving_obligation_id) {
            $obligation = SavingObligation::find($savingTransaction->saving_obligation_id);
            if ($obligation) {
                NotificationService::notifyObligationPayment($obligation, $savingTransaction);
            }
        }

        // If transaction is immediately confirmed, notify member about successful payment
        if ($savingTransaction->confirmation_status === 'confirmed') {
            // Load savingAccount relationship if not loaded
            if (!$savingTransaction->relationLoaded('savingAccount')) {
                $savingTransaction->load('savingAccount.member');
            }

            $member = $savingTransaction->savingAccount?->member;

            if ($member) {
                $obligation = $savingTransaction->saving_obligation_id ?
                    SavingObligation::find($savingTransaction->saving_obligation_id) : null;

                NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);
            }

            // Post to cash ledger only for deposit-like transactions (pokok/wajib/sukarela)
            $type = strtolower((string) $savingTransaction->transaction_type);
            if (in_array($type, ['pokok', 'wajib', 'sukarela'], true)) {
                CashLedgerService::post('saving_transaction', $savingTransaction);
            }
        }
    }

    /**
     * Handle the SavingTransaction "updated" event.
     */
    public function updated(SavingTransaction $savingTransaction): void
    {
        // Check if confirmation status changed
        if ($savingTransaction->isDirty('confirmation_status')) {
            // Load savingAccount relationship if not loaded
            if (!$savingTransaction->relationLoaded('savingAccount')) {
                $savingTransaction->load('savingAccount.member');
            }

            $member = $savingTransaction->savingAccount?->member;

            if ($savingTransaction->confirmation_status === 'confirmed' && $member) {
                // Notify member about transaction confirmation
                NotificationService::notifyMemberTransactionConfirmed($member, $savingTransaction);

                // Also notify about successful payment
                $obligation = $savingTransaction->saving_obligation_id ?
                    SavingObligation::find($savingTransaction->saving_obligation_id) : null;
                NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);

                // Post to cash ledger only for deposit-like transactions (pokok/wajib/sukarela)
                $type = strtolower((string) $savingTransaction->transaction_type);
                if (in_array($type, ['pokok', 'wajib', 'sukarela'], true)) {
                    CashLedgerService::post('saving_transaction', $savingTransaction);
                }
            } elseif ($savingTransaction->confirmation_status === 'rejected' && $member) {
                // Notify member about transaction rejection
                $reason = $savingTransaction->rejection_reason ?? null;
                NotificationService::notifyMemberTransactionRejected($member, $savingTransaction, $reason);

                // Reverse ledger if previously posted
                CashLedgerService::reverse('saving_transaction', $savingTransaction);
            } else {
                // Any non-confirmed state should ensure ledger is reversed
                CashLedgerService::reverse('saving_transaction', $savingTransaction);
            }
        }
    }

    /**
     * Handle the SavingTransaction "deleted" event.
     */
    public function deleted(SavingTransaction $savingTransaction): void
    {
        //
    }

    /**
     * Handle the SavingTransaction "restored" event.
     */
    public function restored(SavingTransaction $savingTransaction): void
    {
        //
    }

    /**
     * Handle the SavingTransaction "force deleted" event.
     */
    public function forceDeleted(SavingTransaction $savingTransaction): void
    {
        //
    }
}
