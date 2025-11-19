<?php

namespace App\Observers;

use App\Models\SavingTransaction;
use App\Models\SavingObligation;
use App\Services\NotificationService;
use App\Services\CashLedgerService;
use App\Services\AutoJournalService;
use Illuminate\Support\Facades\Log;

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

        // If transaction is immediately confirmed, create journal entry
        // AutoJournalService will check for existing journal to avoid duplicates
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

            // Create auto journal entry (draft status)
            // AutoJournalService will check for existing journal to avoid duplicates
            AutoJournalService::createFromSavingTransaction($savingTransaction);
        }
    }

    /**
     * Handle the SavingTransaction "updated" event.
     */
    public function updated(SavingTransaction $savingTransaction): void
    {
        // Check if confirmation status changed
        if ($savingTransaction->isDirty('confirmation_status')) {
            Log::info("SavingTransactionObserver: confirmation_status changed for transaction #{$savingTransaction->id} to '{$savingTransaction->confirmation_status}'");
            // Load savingAccount relationship if not loaded
            if (!$savingTransaction->relationLoaded('savingAccount')) {
                $savingTransaction->load('savingAccount.member');
            }

            $member = $savingTransaction->savingAccount?->member;

            if ($savingTransaction->confirmation_status === 'confirmed') {
                // Notify member about transaction confirmation (only if member exists)
                if ($member) {
                    NotificationService::notifyMemberTransactionConfirmed($member, $savingTransaction);

                    // Also notify about successful payment
                    $obligation = $savingTransaction->saving_obligation_id ?
                        SavingObligation::find($savingTransaction->saving_obligation_id) : null;
                    NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);
                }

                // Post to cash ledger only for deposit-like transactions (pokok/wajib/sukarela)
                $type = strtolower((string) $savingTransaction->transaction_type);
                if (in_array($type, ['pokok', 'wajib', 'sukarela'], true)) {
                    CashLedgerService::post('saving_transaction', $savingTransaction);
                }

                // Create auto journal entry (draft status) - always create regardless of member
                $journal = AutoJournalService::createFromSavingTransaction($savingTransaction);
                if ($journal) {
                    Log::info("SavingTransactionObserver: Auto journal created successfully for transaction #{$savingTransaction->id}: {$journal->journal_number}");
                } else {
                    Log::error("SavingTransactionObserver: Failed to create auto journal for transaction #{$savingTransaction->id}");
                }
            } elseif ($savingTransaction->confirmation_status === 'rejected') {
                // Notify member about transaction rejection (only if member exists)
                if ($member) {
                    $reason = $savingTransaction->rejection_reason ?? null;
                    NotificationService::notifyMemberTransactionRejected($member, $savingTransaction, $reason);
                }

                // Reverse ledger if previously posted
                CashLedgerService::reverse('saving_transaction', $savingTransaction);

                // Create reversal journal entry
                $reversalJournal = AutoJournalService::reverseFromSavingTransaction($savingTransaction);
                if ($reversalJournal) {
                    Log::info("SavingTransactionObserver: Reversal journal created successfully for transaction #{$savingTransaction->id}: {$reversalJournal->journal_number}");
                } else {
                    Log::warning("SavingTransactionObserver: Failed to create reversal journal for transaction #{$savingTransaction->id}");
                }
            } else {
                // Any non-confirmed state should ensure ledger is reversed
                CashLedgerService::reverse('saving_transaction', $savingTransaction);

                // Create reversal journal entry if journal exists
                $reversalJournal = AutoJournalService::reverseFromSavingTransaction($savingTransaction);
                if ($reversalJournal) {
                    Log::info("SavingTransactionObserver: Reversal journal created for non-confirmed state for transaction #{$savingTransaction->id}: {$reversalJournal->journal_number}");
                }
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
