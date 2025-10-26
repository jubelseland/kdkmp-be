<?php

namespace App\Observers;

use App\Models\SavingTransaction;
use App\Models\SavingObligation;
use App\Services\NotificationService;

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
            $member = $savingTransaction->savingAccount->member;
            $obligation = $savingTransaction->saving_obligation_id ?
                SavingObligation::find($savingTransaction->saving_obligation_id) : null;

            NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);
        }
    }

    /**
     * Handle the SavingTransaction "updated" event.
     */
    public function updated(SavingTransaction $savingTransaction): void
    {
        // Check if confirmation status changed
        if ($savingTransaction->isDirty('confirmation_status')) {
            $member = $savingTransaction->savingAccount->member;

            if ($savingTransaction->confirmation_status === 'confirmed') {
                // Notify member about transaction confirmation
                NotificationService::notifyMemberTransactionConfirmed($member, $savingTransaction);

                // Also notify about successful payment
                $obligation = $savingTransaction->saving_obligation_id ?
                    SavingObligation::find($savingTransaction->saving_obligation_id) : null;
                NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);
            } elseif ($savingTransaction->confirmation_status === 'rejected') {
                // Notify member about transaction rejection
                $reason = $savingTransaction->rejection_reason ?? null;
                NotificationService::notifyMemberTransactionRejected($member, $savingTransaction, $reason);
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
