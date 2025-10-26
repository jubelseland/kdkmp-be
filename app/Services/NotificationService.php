<?php

namespace App\Services;

use App\Models\User;
use App\Models\SavingTransaction;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class NotificationService
{
  /**
   * Send notification to cooperative admins about new transaction
   */
  public static function notifyNewTransaction(SavingTransaction $transaction)
  {
    try {
      // Get all admin users for this cooperative using role-based approach
      $adminUsers = User::where('cooperative_id', $transaction->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($adminUsers->isEmpty()) {
        Log::warning("No admin users found for cooperative {$transaction->cooperative_id}");
        return;
      }

      // Get transaction details
      $memberName = $transaction->savingAccount->member->user->name ?? 'Unknown';
      $memberNumber = $transaction->savingAccount->member->member_number ?? 'N/A';
      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = self::getTransactionTypeDisplay($transaction->transaction_type);

      // Send Filament notification to each admin
      foreach ($adminUsers as $admin) {
        Notification::make()
          ->title('Transaksi Baru')
          ->icon('heroicon-o-currency-dollar')
          ->body("Anggota {$memberName} ({$memberNumber}) melakukan {$type} sebesar Rp {$amount}")
          ->sendToDatabase($admin, isEventDispatched: true);
      }

      Log::info("Transaction notification sent to {$adminUsers->count()} admins for transaction {$transaction->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send transaction notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to cooperative admins about obligation payment
   */
  public static function notifyObligationPayment(SavingObligation $obligation, SavingTransaction $transaction)
  {
    try {
      // Get all admin users for this cooperative using role-based approach
      $adminUsers = User::where('cooperative_id', $obligation->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($adminUsers->isEmpty()) {
        Log::warning("No admin users found for cooperative {$obligation->cooperative_id}");
        return;
      }

      // Get obligation payment details
      $memberName = $obligation->member->user->name ?? 'Unknown';
      $memberNumber = $obligation->member->member_number ?? 'N/A';
      $amount = number_format($transaction->amount, 0, ',', '.');
      $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
      $savingType = $obligation->savingType->name ?? 'Simpanan';

      // Send Filament notification to each admin
      foreach ($adminUsers as $admin) {
        Notification::make()
          ->title('Pembayaran Tagihan Wajib')
          ->icon('heroicon-o-check-circle')
          ->success()
          ->body("Anggota {$memberName} ({$memberNumber}) membayar {$savingType} periode {$period} sebesar Rp {$amount}")
          ->sendToDatabase($admin, isEventDispatched: true);
      }

      Log::info("Obligation payment notification sent to {$adminUsers->count()} admins for obligation {$obligation->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send obligation payment notification: " . $e->getMessage());
    }
  }


  /**
   * Get transaction type display
   */
  private static function getTransactionTypeDisplay(string $type): string
  {
    $typeMap = [
      'pokok' => 'setoran pokok',
      'wajib' => 'setoran wajib',
      'sukarela' => 'setoran sukarela',
      'penarikan' => 'penarikan'
    ];

    return $typeMap[$type] ?? $type;
  }

  /**
   * Format period display
   */
  private static function formatPeriod(int $year, int $month): string
  {
    $monthNames = [
      1 => 'Januari',
      2 => 'Februari',
      3 => 'Maret',
      4 => 'April',
      5 => 'Mei',
      6 => 'Juni',
      7 => 'Juli',
      8 => 'Agustus',
      9 => 'September',
      10 => 'Oktober',
      11 => 'November',
      12 => 'Desember'
    ];

    return $monthNames[$month] . ' ' . $year;
  }

  /**
   * Send notification to member about transaction confirmation
   */
  public static function notifyMemberTransactionConfirmed($member, $transaction)
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = self::getTransactionTypeDisplay($transaction->transaction_type);
      $referenceNumber = $transaction->reference_number;

      Notification::make()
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
  public static function notifyMemberTransactionRejected($member, $transaction, $reason = null)
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $type = self::getTransactionTypeDisplay($transaction->transaction_type);
      $referenceNumber = $transaction->reference_number;
      $reasonText = $reason ? " Alasan: {$reason}" : "";

      Notification::make()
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
  public static function notifyMemberPaymentSuccess($member, $transaction, $obligation = null)
  {
    try {
      if (!$member->user) {
        return;
      }

      $amount = number_format($transaction->amount, 0, ',', '.');
      $referenceNumber = $transaction->reference_number;

      if ($obligation) {
        // Payment for obligation
        $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
        $savingType = $obligation->savingType->name ?? 'Simpanan';

        Notification::make()
          ->title('Pembayaran Berhasil')
          ->icon('heroicon-o-check-circle')
          ->success()
          ->body("Pembayaran {$savingType} periode {$period} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} berhasil diproses")
          ->sendToDatabase($member->user, isEventDispatched: true);
      } else {
        // Regular deposit
        $type = self::getTransactionTypeDisplay($transaction->transaction_type);

        Notification::make()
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
   * Send notification to admins about new member registration
   */
  public static function notifyAdminsNewMember($member)
  {
    try {
      $admins = User::where('cooperative_id', $member->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($admins->isEmpty()) {
        Log::warning("No admin users found for cooperative {$member->cooperative_id}");
        return;
      }

      foreach ($admins as $admin) {
        Notification::make()
          ->title('Pendaftaran Anggota Baru')
          ->icon('heroicon-o-user-plus')
          ->body("Anggota baru '{$member->full_name}' menunggu persetujuan")
          ->sendToDatabase($admin, isEventDispatched: true);
      }

      Log::info("New member notification sent to {$admins->count()} admins for member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send new member notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about approval
   */
  public static function notifyMemberApproved($member)
  {
    try {
      if (!$member->user) {
        return;
      }

      // Cari Simpanan Pokok untuk mendapatkan amount
      $pokokSavingType = SavingType::where('cooperative_id', $member->cooperative_id)
        ->where('name', 'LIKE', '%pokok%')
        ->where('is_active', true)
        ->first();

      $pokokAmount = $pokokSavingType ? number_format($pokokSavingType->minimum_amount, 0, ',', '.') : '0';

      Notification::make()
        ->title('Pendaftaran Disetujui')
        ->icon('heroicon-o-check-circle')
        ->success()
        ->body("Selamat! Pendaftaran Anda sebagai anggota telah disetujui. Rekening simpanan telah dibuat dan Anda memiliki kewajiban Simpanan Pokok sebesar Rp {$pokokAmount}")
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Member approval notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send member approval notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about rejection
   */
  public static function notifyMemberRejected($member, $reason = null)
  {
    try {
      if (!$member->user) {
        return;
      }

      Notification::make()
        ->title('Pendaftaran Ditolak')
        ->icon('heroicon-o-x-circle')
        ->danger()
        ->body("Maaf, pendaftaran Anda ditolak" . ($reason ? ". Alasan: {$reason}" : ""))
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Member rejection notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send member rejection notification: " . $e->getMessage());
    }
  }

  /**
   * Send notification to member about obligation release
   */
  public static function notifyMemberObligationReleased($member, $obligation)
  {
    try {
      if (!$member->user) {
        return;
      }

      $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
      $savingType = $obligation->savingType->name ?? 'Simpanan';
      $amount = number_format($obligation->obligated_amount, 0, ',', '.');

      Notification::make()
        ->title('Tagihan Baru Tersedia')
        ->icon('heroicon-o-document-text')
        ->warning()
        ->body("Tagihan {$savingType} periode {$period} sebesar Rp {$amount} telah tersedia untuk dibayar")
        ->sendToDatabase($member->user, isEventDispatched: true);

      Log::info("Obligation release notification sent to member {$member->id}");
    } catch (\Exception $e) {
      Log::error("Failed to send obligation release notification: " . $e->getMessage());
    }
  }
}
