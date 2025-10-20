<?php

namespace App\Observers;

use App\Models\Loan;

class LoanObserver
{
  /**
   * Handle the Loan "created" event.
   */
  public function created(Loan $loan): void
  {
    // Schedule akan di-generate ketika status berubah menjadi active
  }

  /**
   * Handle the Loan "updated" event.
   */
  public function updated(Loan $loan): void
  {
    // Generate schedule ketika status berubah menjadi 'active' dan belum ada schedule
    if ($loan->status === 'active' && !$loan->hasSchedules()) {
      $loan->generateSchedules();
    }
  }

  /**
   * Handle the Loan "deleted" event.
   */
  public function deleted(Loan $loan): void
  {
    // Hapus semua schedule terkait
    $loan->loanSchedules()->delete();
  }

  /**
   * Handle the Loan "restored" event.
   */
  public function restored(Loan $loan): void
  {
    // Restore schedule jika diperlukan
  }

  /**
   * Handle the Loan "force deleted" event.
   */
  public function forceDeleted(Loan $loan): void
  {
    // Force delete schedule jika diperlukan
    $loan->loanSchedules()->forceDelete();
  }
}
