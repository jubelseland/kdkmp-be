<?php

namespace App\Observers;

use App\Models\LoanPayment;
use App\Services\NotificationService;
use App\Services\CashLedgerService;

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
          break;
        case 'rejected':
          // Payment was rejected - notification already sent in RejectPaymentAction
          // Reverse ledger if payment was previously confirmed
          if ($oldStatus === 'confirmed') {
            CashLedgerService::reverse('loan_payment', $loanPayment);
          }
          break;
        default:
          // For any other status change from confirmed, reverse the ledger
          if ($oldStatus === 'confirmed') {
            CashLedgerService::reverse('loan_payment', $loanPayment);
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
