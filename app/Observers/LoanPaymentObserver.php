<?php

namespace App\Observers;

use App\Models\LoanPayment;
use App\Services\NotificationService;
use App\Services\CashLedgerService;
use App\Services\AutoJournalService;
use Illuminate\Support\Facades\Log;

class LoanPaymentObserver
{
  /**
   * Handle the LoanPayment "created" event.
   */
  public function created(LoanPayment $loanPayment): void
  {
    // Notify admins about new loan payment
    NotificationService::notifyAdminsNewLoanPayment($loanPayment);

    // Post to cash ledger if payment is immediately confirmed
    if ($loanPayment->status === 'confirmed') {
      CashLedgerService::post('loan_payment', $loanPayment);
      // Create auto journal entry (draft status)
      $journal = AutoJournalService::createFromLoanPayment($loanPayment);
      if ($journal) {
        Log::info("LoanPaymentObserver: Auto journal created successfully for loan payment #{$loanPayment->id}: {$journal->journal_number}");
      } else {
        Log::error("LoanPaymentObserver: Failed to create auto journal for loan payment #{$loanPayment->id}");
      }
    }
  }

  /**
   * Handle the LoanPayment "updated" event.
   */
  public function updated(LoanPayment $loanPayment): void
  {
    // Check if status changed
    if ($loanPayment->isDirty('status')) {
      $oldStatus = $loanPayment->getOriginal('status');
      $newStatus = $loanPayment->status;

      switch ($newStatus) {
        case 'confirmed':
          // Payment was approved - notification already sent in ApprovePaymentAction
          // Post to cash ledger when payment is confirmed
          CashLedgerService::post('loan_payment', $loanPayment);
          // Create auto journal entry (draft status)
          $journal = AutoJournalService::createFromLoanPayment($loanPayment);
          if ($journal) {
            Log::info("LoanPaymentObserver: Auto journal created successfully for loan payment #{$loanPayment->id}: {$journal->journal_number}");
          } else {
            Log::error("LoanPaymentObserver: Failed to create auto journal for loan payment #{$loanPayment->id}");
          }
          break;
        case 'rejected':
          // Payment was rejected - notification already sent in RejectPaymentAction
          // Reverse ledger if payment was previously confirmed
          if ($oldStatus === 'confirmed') {
            CashLedgerService::reverse('loan_payment', $loanPayment);
            // Create reversal journal entry
            $reversalJournal = AutoJournalService::reverseFromLoanPayment($loanPayment);
            if ($reversalJournal) {
              Log::info("LoanPaymentObserver: Reversal journal created successfully for loan payment #{$loanPayment->id}: {$reversalJournal->journal_number}");
            } else {
              Log::warning("LoanPaymentObserver: Failed to create reversal journal for loan payment #{$loanPayment->id}");
            }
          }
          break;
        default:
          // For any other status change from confirmed, reverse the ledger
          if ($oldStatus === 'confirmed') {
            CashLedgerService::reverse('loan_payment', $loanPayment);
            // Create reversal journal entry
            $reversalJournal = AutoJournalService::reverseFromLoanPayment($loanPayment);
            if ($reversalJournal) {
              Log::info("LoanPaymentObserver: Reversal journal created for non-confirmed state for loan payment #{$loanPayment->id}: {$reversalJournal->journal_number}");
            }
          }
          break;
      }
    }
  }

  /**
   * Handle the LoanPayment "deleted" event.
   */
  public function deleted(LoanPayment $loanPayment): void
  {
    // Reverse ledger entry if payment was confirmed
    if ($loanPayment->status === 'confirmed') {
      CashLedgerService::reverse('loan_payment', $loanPayment);
      // Create reversal journal entry
      $reversalJournal = AutoJournalService::reverseFromLoanPayment($loanPayment);
      if ($reversalJournal) {
        Log::info("LoanPaymentObserver: Reversal journal created for deleted loan payment #{$loanPayment->id}: {$reversalJournal->journal_number}");
      }
    }
  }

  /**
   * Handle the LoanPayment "restored" event.
   */
  public function restored(LoanPayment $loanPayment): void
  {
    // Handle payment restoration if needed
  }

  /**
   * Handle the LoanPayment "force deleted" event.
   */
  public function forceDeleted(LoanPayment $loanPayment): void
  {
    // Handle force deletion if needed
  }
}
