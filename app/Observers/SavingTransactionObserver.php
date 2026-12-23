<?php

namespace App\Observers;

use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Services\AutoJournalService;
use App\Services\MemberCreditJournalService;
use App\Services\NotificationService;
use App\Services\SavingBalancePaymentService;
use App\Services\ShuPayoutService;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Illuminate\Support\Facades\Log;

class SavingTransactionObserver
{
    /**
     * Handle the SavingTransaction "created" event.
     */
    public function created(SavingTransaction $savingTransaction): void
    {
        // Jasa simpanan dijurnal sekaligus per proses bulanan (SavingInterestService), bukan sebagai setoran.
        if ($savingTransaction->transaction_type === 'jasa') {
            return;
        }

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
            if (! $savingTransaction->relationLoaded('savingAccount')) {
                $savingTransaction->load('savingAccount.member');
            }

            $member = $savingTransaction->savingAccount?->member;

            if ($member) {
                $obligation = $savingTransaction->saving_obligation_id ?
                    SavingObligation::find($savingTransaction->saving_obligation_id) : null;

                NotificationService::notifyMemberPaymentSuccess($member, $savingTransaction, $obligation);
            }

            $this->postJournal($savingTransaction);

            $this->enqueueSimkopdesReportIfConfigured($savingTransaction);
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
            if (! $savingTransaction->relationLoaded('savingAccount')) {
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

                $this->postJournal($savingTransaction);

                $this->enqueueSimkopdesReportIfConfigured($savingTransaction);
            } elseif ($savingTransaction->confirmation_status === 'rejected') {
                // Notify member about transaction rejection (only if member exists)
                if ($member) {
                    $reason = $savingTransaction->rejection_reason ?? null;
                    NotificationService::notifyMemberTransactionRejected($member, $savingTransaction, $reason);
                }

                // Create reversal journal entry
                $reversalJournal = AutoJournalService::reverseFromSavingTransaction($savingTransaction);
                if ($reversalJournal) {
                    Log::info("SavingTransactionObserver: Reversal journal created successfully for transaction #{$savingTransaction->id}: {$reversalJournal->journal_number}");
                } else {
                    Log::warning("SavingTransactionObserver: Failed to create reversal journal for transaction #{$savingTransaction->id}");
                }
            } else {
                // Create reversal journal entry if journal exists
                $reversalJournal = AutoJournalService::reverseFromSavingTransaction($savingTransaction);
                if ($reversalJournal) {
                    Log::info("SavingTransactionObserver: Reversal journal created for non-confirmed state for transaction #{$savingTransaction->id}: {$reversalJournal->journal_number}");
                }
            }
        }
    }

    /**
     * Kegagalan jurnal tidak membatalkan transaksi (uang sudah diterima), tetapi pengurus harus tahu.
     */
    private function postJournal(SavingTransaction $transaction): void
    {
        // Pencairan SHU dijurnal sendiri oleh ShuPayoutService, jadi bukan kegagalan jurnal.
        if (str_contains((string) $transaction->description, ShuPayoutService::PAYOUT_MARKER)) {
            return;
        }

        // Sengaja tanpa jurnal kas: jurnalnya ikut potong simpanan kredit anggota atau jurnal penjualan.
        if (str_contains((string) $transaction->description, MemberCreditJournalService::SAVING_OFFSET_MARKER)
            || str_contains((string) $transaction->description, SavingBalancePaymentService::PAYMENT_MARKER)) {
            return;
        }

        if (AutoJournalService::createFromSavingTransaction($transaction) === null) {
            NotificationService::notifyJournalFailed($transaction);
        }
    }

    private function enqueueSimkopdesReportIfConfigured(SavingTransaction $transaction): void
    {
        if (! (bool) config('simkopdes.enabled')) {
            return;
        }

        app(SimkopdesOutboxService::class)->enqueueCooperativeSaving($transaction);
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
