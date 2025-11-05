<?php

namespace App\Observers;

use App\Models\Loan;
use App\Services\NotificationService;
use App\Services\CashLedgerService;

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
          // Post to cash ledger when loan is disbursed
          CashLedgerService::post('loan', $loan);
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
    // Reverse ledger entry if loan was disbursed
    if ($loan->status === 'active' && $loan->disbursement_date !== null) {
      CashLedgerService::reverse('loan', $loan);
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
