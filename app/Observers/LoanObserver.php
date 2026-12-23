<?php

namespace App\Observers;

use App\Models\Loan;
use App\Services\AutoJournalService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;

class LoanObserver
{
    /**
     * Handle the Loan "created" event.
     */
    public function created(Loan $loan): void
    {
        // Notify admins about new loan application
        NotificationService::notifyAdminsNewLoanApplication($loan);
    }

    /**
     * Handle the Loan "updated" event.
     */
    public function updated(Loan $loan): void
    {
        // Check if status changed
        if ($loan->isDirty('status')) {
            $oldStatus = $loan->getOriginal('status');
            $newStatus = $loan->status;

            switch ($newStatus) {
                case 'approved':
                    NotificationService::notifyMemberLoanApproved($loan);
                    break;
                case 'rejected':
                    NotificationService::notifyMemberLoanRejected($loan);
                    break;
                case 'active':
                    // Generate loan schedules when loan is disbursed
                    $loan->generateSchedules();
                    NotificationService::notifyMemberLoanDisbursed($loan);
                    // Create auto journal entry (draft status)
                    $journal = AutoJournalService::createFromLoan($loan);
                    if ($journal) {
                        Log::info("LoanObserver: Auto journal created successfully for loan #{$loan->id}: {$journal->journal_number}");
                    } else {
                        Log::error("LoanObserver: Failed to create auto journal for loan #{$loan->id}");
                        NotificationService::notifyAdminsLoanJournalFailed((int) $loan->cooperative_id, 'pencairan pinjaman', (string) $loan->loan_number);
                    }
                    break;
                case 'cancelled':
                    NotificationService::notifyMemberLoanCancelled($loan);
                    break;
                case 'completed':
                    NotificationService::notifyMemberLoanCompleted($loan);
                    break;
                case 'defaulted':
                    NotificationService::notifyMemberLoanDefaulted($loan);
                    break;
            }
        }
    }

    /**
     * Handle the Loan "deleted" event.
     */
    public function deleted(Loan $loan): void
    {
        if ($loan->status === 'active' && $loan->disbursement_date !== null) {
            // Create reversal journal entry
            $reversalJournal = AutoJournalService::reverseFromLoan($loan);
            if ($reversalJournal) {
                Log::info("LoanObserver: Reversal journal created successfully for loan #{$loan->id}: {$reversalJournal->journal_number}");
            } else {
                Log::warning("LoanObserver: Failed to create reversal journal for loan #{$loan->id}");
            }
        }
    }

    /**
     * Handle the Loan "restored" event.
     */
    public function restored(Loan $loan): void
    {
        // Handle loan restoration if needed
    }

    /**
     * Handle the Loan "force deleted" event.
     */
    public function forceDeleted(Loan $loan): void
    {
        // Handle force deletion if needed
    }
}
