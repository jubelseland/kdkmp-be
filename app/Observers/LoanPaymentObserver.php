<?php

namespace App\Observers;

use App\Models\LoanPayment;
use App\Services\NotificationService;

class LoanPaymentObserver
{
  /**
   * Handle the LoanPayment "created" event.
   */
  public function created(LoanPayment $loanPayment): void
  {
    // Notify admins about new loan payment
    NotificationService::notifyAdminsNewLoanPayment($loanPayment);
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
          break;
        case 'rejected':
          // Payment was rejected - notification already sent in RejectPaymentAction
          break;
      }
    }
  }

  /**
   * Handle the LoanPayment "deleted" event.
   */
  public function deleted(LoanPayment $loanPayment): void
  {
    // Handle payment deletion if needed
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
