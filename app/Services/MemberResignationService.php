<?php

namespace App\Services;

use App\Models\MemberResignation;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\NotificationService;

class MemberResignationService
{
  /**
   * Approve member resignation and create withdrawal transactions
   * 
   * @param MemberResignation $resignation
   * @param int $approvedBy
   * @param string|null $notes
   * @return void
   */
  public function approve(MemberResignation $resignation, int $approvedBy, ?string $notes = null): void
  {
    DB::transaction(function () use ($resignation, $approvedBy, $notes) {
      // Update resignation status
      $resignation->update([
        'status' => 'approved',
        'approval_date' => now(),
        'approved_by' => $approvedBy,
        'approval_notes' => $notes,
        'resign_date' => now(),
      ]);

      // Update member status
      $member = $resignation->member;
      $member->update([
        'membership_status' => 'resigned',
        'resign_date' => now(),
      ]);

      // Get saving accounts for pokok and wajib
      $savingTypes = SavingType::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->where(function ($query) {
          $query->where('code', 'like', '%POKOK%')
            ->orWhere('code', 'like', '%WAJIB%')
            ->orWhere('name', 'like', '%pokok%')
            ->orWhere('name', 'like', '%wajib%');
        })
        ->get();

      // Get cash payment method (default for resignation withdrawal)
      $cashPaymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
        ->where('type', 'cash')
        ->where('is_active', true)
        ->first();

      if (!$cashPaymentMethod) {
        Log::warning("No cash payment method found for cooperative {$member->cooperative_id}");
        // Try to get any active payment method
        $cashPaymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
          ->where('is_active', true)
          ->first();
      }

      if (!$cashPaymentMethod) {
        throw new \Exception('Tidak ada metode pembayaran yang tersedia untuk transaksi penarikan');
      }

      // Create withdrawal transactions for pokok and wajib
      foreach ($savingTypes as $savingType) {
        $savingAccount = SavingAccount::where('member_id', $member->id)
          ->where('saving_type_id', $savingType->id)
          ->where('cooperative_id', $member->cooperative_id)
          ->first();

        if (!$savingAccount || $savingAccount->balance <= 0) {
          Log::info("Skipping withdrawal for saving type {$savingType->name} - no account or zero balance");
          continue;
        }

        // Generate reference number
        $referenceNumber = $this->generateTransactionReferenceNumber();

        // Get transaction type from saving type
        $transactionType = $this->getTransactionTypeFromSavingType($savingType->name);

        // Create withdrawal transaction
        $transaction = SavingTransaction::create([
          'cooperative_id' => $member->cooperative_id,
          'saving_account_id' => $savingAccount->id,
          'reference_number' => $referenceNumber,
          'transaction_type' => 'penarikan',
          'amount' => $savingAccount->balance,
          'balance_before' => $savingAccount->balance,
          'balance_after' => 0, // Will be updated when confirmed
          'payment_method_id' => $cashPaymentMethod->id,
          'transfer_proof' => null,
          'confirmation_status' => 'confirmed', // Auto-confirmed for resignation
          'description' => "Penarikan saldo {$savingType->name} - Pengunduran diri anggota",
          'transaction_date' => now()->toDateString(),
          'processed_by' => $approvedBy,
        ]);

        // Update saving account balance
        $savingAccount->update([
          'balance' => 0,
          'total_withdrawals' => $savingAccount->total_withdrawals + $transaction->amount,
        ]);

        Log::info("Created withdrawal transaction for resignation: {$referenceNumber} - Amount: {$transaction->amount}");
      }

      // Send notification to member about resignation approval
      NotificationService::notifyMemberResignationApproved($member, $resignation);
    });
  }

  /**
   * Reject member resignation
   * 
   * @param MemberResignation $resignation
   * @param int $rejectedBy
   * @param string|null $notes
   * @return void
   */
  public function reject(MemberResignation $resignation, int $rejectedBy, ?string $notes = null): void
  {
    $resignation->update([
      'status' => 'rejected',
      'approval_date' => now(),
      'approved_by' => $rejectedBy,
      'approval_notes' => $notes,
    ]);

    // Send notification to member about resignation rejection
    $member = $resignation->member;
    NotificationService::notifyMemberResignationRejected($member, $resignation);
  }

  /**
   * Generate unique transaction reference number
   */
  private function generateTransactionReferenceNumber(): string
  {
    $prefix = 'TRX';
    $date = now();
    $day = $date->format('d');
    $month = $date->format('m');
    $year = $date->format('Y');
    $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

    $referenceNumber = $prefix . $day . $month . $year . $random;

    // Ensure uniqueness
    while (SavingTransaction::where('reference_number', $referenceNumber)->exists()) {
      $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));
      $referenceNumber = $prefix . $day . $month . $year . $random;
    }

    return $referenceNumber;
  }

  /**
   * Get transaction type from saving type name
   */
  private function getTransactionTypeFromSavingType(string $savingTypeName): string
  {
    $name = strtoupper(trim($savingTypeName));

    if (strpos($name, 'POKOK') !== false) {
      return 'pokok';
    } elseif (strpos($name, 'WAJIB') !== false) {
      return 'wajib';
    } elseif (strpos($name, 'SUKARELA') !== false) {
      return 'sukarela';
    } else {
      return 'sukarela';
    }
  }
}
