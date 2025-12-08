<?php

namespace App\Observers;

use App\Models\ProgramTransaction;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Services\NotificationService;
use App\Services\AutoJournalService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ProgramTransactionObserver
{
  /**
   * Handle the ProgramTransaction "created" event.
   */
  public function created(ProgramTransaction $transaction): void
  {
    // Send notification to admin about new transaction
    $this->notifyAdminsNewTransaction($transaction);

    // If this is an obligation payment, send specific notification
    if ($transaction->program_obligation_id) {
      $obligation = ProgramObligation::find($transaction->program_obligation_id);
      if ($obligation) {
        $this->notifyAdminsObligationPayment($obligation, $transaction);
      }
    }

    // If transaction is immediately confirmed, handle confirmation logic
    if ($transaction->confirmation_status === 'confirmed') {
      $this->handleConfirmedTransaction($transaction);
    }
  }

  /**
   * Handle the ProgramTransaction "updated" event.
   */
  public function updated(ProgramTransaction $transaction): void
  {
    // Check if confirmation status changed
    if ($transaction->isDirty('confirmation_status')) {
      Log::info("ProgramTransactionObserver: confirmation_status changed for transaction #{$transaction->id} to '{$transaction->confirmation_status}'");

      // Load relationships if not loaded
      if (!$transaction->relationLoaded('programAccount')) {
        $transaction->load('programAccount.member');
      }

      $member = $transaction->programAccount?->member;

      if ($transaction->confirmation_status === 'confirmed') {
        $this->handleConfirmedTransaction($transaction);
      } elseif ($transaction->confirmation_status === 'rejected') {
        $this->handleRejectedTransaction($transaction, $member);
      }
    }
  }

  /**
   * Handle confirmed transaction
   */
  protected function handleConfirmedTransaction(ProgramTransaction $transaction): void
  {
    // Load relationships if not loaded
    if (!$transaction->relationLoaded('programAccount')) {
      $transaction->load('programAccount.member');
    }

    $member = $transaction->programAccount?->member;

    // Notify member about transaction confirmation (only if member exists)
    if ($member && $member->user) {
      $this->notifyMemberTransactionConfirmed($member, $transaction);

      // Also notify about successful payment if this is a deposit
      if ($transaction->transaction_type === 'deposit') {
        $obligation = $transaction->program_obligation_id ?
          ProgramObligation::find($transaction->program_obligation_id) : null;
        $this->notifyMemberPaymentSuccess($member, $transaction, $obligation);
      }
    }

    // Update account status if target reached (backup check)
    $this->checkAndUpdateAccountStatus($transaction);

    // Create auto journal entry (draft status)
    try {
      $journal = AutoJournalService::createFromProgramTransaction($transaction);
      if ($journal) {
        Log::info("ProgramTransactionObserver: Auto journal created successfully for transaction #{$transaction->id}: {$journal->journal_number}");
      } else {
        Log::warning("ProgramTransactionObserver: Auto journal not created for transaction #{$transaction->id} (service returned null)");
      }
    } catch (\Throwable $e) {
      Log::error("ProgramTransactionObserver: Failed to create auto journal for transaction #{$transaction->id}: " . $e->getMessage());
    }
  }

  /**
   * Handle rejected transaction
   */
  protected function handleRejectedTransaction(ProgramTransaction $transaction, $member): void
  {
    // Notify member about transaction rejection (only if member exists)
    if ($member && $member->user) {
      $reason = $transaction->rejection_reason ?? null;
      $this->notifyMemberTransactionRejected($member, $transaction, $reason);
    }
  }

  /**
   * Check and update account status if target reached
   */
  protected function checkAndUpdateAccountStatus(ProgramTransaction $transaction): void
  {
    if ($transaction->transaction_type !== 'deposit') {
      return;
    }

    try {
      $account = $transaction->programAccount;
      if (!$account) {
        return;
      }

      // Refresh account to get latest balance
      $account->refresh();

      // Check if target reached
      if (
        $account->balance >= $account->target_amount &&
        $account->status === 'saving'
      ) {
        $account->update(['status' => 'target_reached']);
        Log::info("ProgramTransactionObserver: Account #{$account->id} status updated to 'target_reached'");

        // Notify member about target reached
        if ($account->member && $account->member->user) {
          $this->notifyMemberTargetReached($account->member, $account);
        }
      }
    } catch (\Exception $e) {
      Log::error("ProgramTransactionObserver: Failed to check account status: " . $e->getMessage());
    }
  }

  /**
   * Send notification to admins about new transaction
   */
  protected function notifyAdminsNewTransaction(ProgramTransaction $transaction): void
  {
    try {
      // Load relationships if not loaded
      if (!$transaction->relationLoaded('programAccount')) {
        $transaction->load('programAccount.member');
      }

      $member = $transaction->programAccount?->member;
      $memberName = $member?->full_name ?? 'Unknown';
      $memberNumber = $member?->member_number ?? 'N/A';
      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = $this->getTransactionTypeDisplay($transaction->transaction_type);
      $referenceNumber = $transaction->reference_number;

      // Get all admin users for this cooperative
      $adminUsers = \App\Models\User::select('id', 'name', 'email', 'cooperative_id')
        ->where('cooperative_id', $transaction->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($adminUsers->isEmpty()) {
        Log::warning("No admin users found for cooperative {$transaction->cooperative_id}");
        return;
      }

      // Send Filament notification to each admin
      foreach ($adminUsers as $admin) {
        \Filament\Notifications\Notification::make()
          ->title('Transaksi Tabungan Baru')
          ->icon('heroicon-o-currency-dollar')
          ->body("Anggota {$memberName} ({$memberNumber}) melakukan {$type} sebesar Rp {$amount} (Ref: {$referenceNumber})")
          ->sendToDatabase($admin, isEventDispatched: true);
      }

      Log::info("Program transaction notification sent to {$adminUsers->count()} admins for transaction {$transaction->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send program transaction notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to admins about obligation payment
   */
  protected function notifyAdminsObligationPayment(ProgramObligation $obligation, ProgramTransaction $transaction): void
  {
    try {
      // Load relationships if not loaded
      if (!$obligation->relationLoaded('programAccount')) {
        $obligation->load('programAccount.member');
      }

      $member = $obligation->programAccount?->member;
      $memberName = $member?->full_name ?? 'Unknown';
      $memberNumber = $member?->member_number ?? 'N/A';
      $amount = number_format($transaction->amount, 0, ',', '.');
      $period = $obligation->period_label;
      $referenceNumber = $transaction->reference_number;

      // Get all admin users for this cooperative
      $adminUsers = \App\Models\User::select('id', 'name', 'email', 'cooperative_id')
        ->where('cooperative_id', $obligation->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($adminUsers->isEmpty()) {
        Log::warning("No admin users found for cooperative {$obligation->cooperative_id}");
        return;
      }

      // Send Filament notification to each admin
      foreach ($adminUsers as $admin) {
        \Filament\Notifications\Notification::make()
          ->title('Pembayaran Tagihan Tabungan')
          ->icon('heroicon-o-check-circle')
          ->success()
          ->body("Anggota {$memberName} ({$memberNumber}) membayar tagihan periode {$period} sebesar Rp {$amount} (Ref: {$referenceNumber})")
          ->sendToDatabase($admin, isEventDispatched: true);
      }

      Log::info("Obligation payment notification sent to {$adminUsers->count()} admins for obligation {$obligation->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send obligation payment notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about transaction confirmation
   */
  protected function notifyMemberTransactionConfirmed($member, ProgramTransaction $transaction): void
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = $this->getTransactionTypeDisplay($transaction->transaction_type);
      $referenceNumber = $transaction->reference_number;

      \Filament\Notifications\Notification::make()
        ->title('Transaksi Dikonfirmasi')
        ->icon('heroicon-o-check-circle')
        ->success()
        ->body("Transaksi {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} telah dikonfirmasi oleh admin")
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Transaction confirmation notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send transaction confirmation notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about transaction rejection
   */
  protected function notifyMemberTransactionRejected($member, ProgramTransaction $transaction, $reason = null): void
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = $this->getTransactionTypeDisplay($transaction->transaction_type);
      $referenceNumber = $transaction->reference_number;
      $reasonText = $reason ? " Alasan: {$reason}" : "";

      \Filament\Notifications\Notification::make()
        ->title('Transaksi Ditolak')
        ->icon('heroicon-o-x-circle')
        ->danger()
        ->body("Transaksi {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} ditolak oleh admin{$reasonText}")
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Transaction rejection notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send transaction rejection notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about successful payment
   */
  protected function notifyMemberPaymentSuccess($member, ProgramTransaction $transaction, ?ProgramObligation $obligation = null): void
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $referenceNumber = $transaction->reference_number;

      if ($obligation) {
        // Payment for obligation
        $period = $obligation->period_label;

        \Filament\Notifications\Notification::make()
          ->title('Pembayaran Berhasil')
          ->icon('heroicon-o-check-circle')
          ->success()
          ->body("Pembayaran tagihan periode {$period} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} berhasil diproses")
          ->sendToDatabase($member->user, isEventDispatched: true);
      } else {
        // Regular deposit
        $type = $this->getTransactionTypeDisplay($transaction->transaction_type);

        \Filament\Notifications\Notification::make()
          ->title('Setoran Berhasil')
          ->icon('heroicon-o-check-circle')
          ->success()
          ->body("Setoran {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} berhasil diproses")
          ->sendToDatabase($member->user, isEventDispatched: true);
      }

      Log::info("Payment success notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send payment success notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about target reached
   */
  protected function notifyMemberTargetReached($member, ProgramAccount $account): void
  {
    try {
      if (!$member->user) {
        return;
      }

      $targetAmount = number_format($account->target_amount, 0, ',', '.');
      $packageName = $account->programPackage?->name ?? 'Paket Tabungan';

      \Filament\Notifications\Notification::make()
        ->title('Target Tabungan Tercapai!')
        ->icon('heroicon-o-trophy')
        ->success()
        ->body("Selamat! Target tabungan Anda untuk {$packageName} sebesar Rp {$targetAmount} telah tercapai. Anda dapat melanjutkan ke tahap booking.")
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Target reached notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send target reached notification: " . $e->getMessage());
    }
  }

  /**
   * Get transaction type display name
   */
  protected function getTransactionTypeDisplay(string $type): string
  {
    return match ($type) {
      'deposit' => 'Setoran',
      'withdrawal' => 'Penarikan',
      'booking' => 'Booking',
      'refund' => 'Refund',
      default => ucfirst($type),
    };
  }

  /**
   * Handle the ProgramTransaction "deleted" event.
   */
  public function deleted(ProgramTransaction $transaction): void
  {
    //
  }

  /**
   * Handle the ProgramTransaction "restored" event.
   */
  public function restored(ProgramTransaction $transaction): void
  {
    //
  }

  /**
   * Handle the ProgramTransaction "force deleted" event.
   */
  public function forceDeleted(ProgramTransaction $transaction): void
  {
    //
  }
}
