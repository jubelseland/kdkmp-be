<?php

namespace App\Console\Commands;

use App\Models\ProgramObligation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Filament\Notifications\Notification;

class SendObligationReminders extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'program:send-obligation-reminders';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Kirim reminder notifikasi untuk tagihan yang akan jatuh tempo (7 hari, 3 hari, hari ini)';

  /**
   * Execute the console command.
   */
  public function handle()
  {
    $this->info('Memulai pengiriman reminder tagihan...');

    $today = now()->startOfDay();
    $threeDaysFromNow = now()->addDays(3)->startOfDay();
    $sevenDaysFromNow = now()->addDays(7)->startOfDay();

    $reminderCount = 0;

    // Reminder 7 hari sebelum jatuh tempo
    $this->sendRemindersForDate($sevenDaysFromNow, 7, $reminderCount);

    // Reminder 3 hari sebelum jatuh tempo
    $this->sendRemindersForDate($threeDaysFromNow, 3, $reminderCount);

    // Reminder hari ini (jatuh tempo)
    $this->sendRemindersForDate($today, 0, $reminderCount);

    $this->info("Selesai! Total {$reminderCount} reminder dikirim.");

    if ($reminderCount > 0) {
      Log::info("SendObligationReminders: Successfully sent {$reminderCount} reminders");
    }

    return Command::SUCCESS;
  }

  /**
   * Send reminders for obligations due on specific date
   */
  protected function sendRemindersForDate($date, int $daysBefore, int &$reminderCount): void
  {
    // Cari obligations yang:
    // 1. Status masih pending (belum dibayar)
    // 2. Due date sesuai dengan tanggal yang dicari
    // 3. Belum lunas (remaining_amount > 0)
    $obligations = ProgramObligation::where('status', 'pending')
      ->whereDate('due_date', $date)
      ->where('remaining_amount', '>', 0)
      ->with(['programAccount.member.user', 'programAccount.programPackage'])
      ->get();

    foreach ($obligations as $obligation) {
      try {
        $member = $obligation->programAccount->member;
        if (!$member || !$member->user) {
          continue;
        }

        $amount = number_format($obligation->remaining_amount, 0, ',', '.');
        $period = $obligation->period_label;
        $packageName = $obligation->programAccount->programPackage?->name ?? 'Paket Tabungan';
        $accountNumber = $obligation->programAccount->account_number;
        $dueDate = $obligation->due_date->format('d/m/Y');

        if ($daysBefore === 0) {
          // Jatuh tempo hari ini
          $title = 'Tagihan Jatuh Tempo Hari Ini';
          $body = "Tagihan {$packageName} periode {$period} sebesar Rp {$amount} jatuh tempo hari ini ({$dueDate}). Silakan lakukan pembayaran segera. (Rek: {$accountNumber})";
          $icon = 'heroicon-o-exclamation-triangle';

          // Kirim notifikasi ke anggota
          Notification::make()
            ->title($title)
            ->icon($icon)
            ->warning()
            ->body($body)
            ->sendToDatabase($member->user, isEventDispatched: true);
        } elseif ($daysBefore === 3) {
          // 3 hari lagi
          $title = 'Reminder: Tagihan Jatuh Tempo 3 Hari Lagi';
          $body = "Tagihan {$packageName} periode {$period} sebesar Rp {$amount} akan jatuh tempo dalam 3 hari ({$dueDate}). Silakan siapkan pembayaran. (Rek: {$accountNumber})";
          $icon = 'heroicon-o-clock';

          // Kirim notifikasi ke anggota
          Notification::make()
            ->title($title)
            ->icon($icon)
            ->info()
            ->body($body)
            ->sendToDatabase($member->user, isEventDispatched: true);
        } else {
          // 7 hari lagi
          $title = 'Reminder: Tagihan Jatuh Tempo 7 Hari Lagi';
          $body = "Tagihan {$packageName} periode {$period} sebesar Rp {$amount} akan jatuh tempo dalam 7 hari ({$dueDate}). Silakan siapkan pembayaran. (Rek: {$accountNumber})";
          $icon = 'heroicon-o-bell';

          // Kirim notifikasi ke anggota
          Notification::make()
            ->title($title)
            ->icon($icon)
            ->info()
            ->body($body)
            ->sendToDatabase($member->user, isEventDispatched: true);
        }

        $reminderCount++;
        $this->line("Sent reminder to {$member->full_name} - {$period} ({$daysBefore} days before)");

        Log::info("SendObligationReminders: Sent reminder to member #{$member->id} for obligation #{$obligation->id} ({$daysBefore} days before)");

        // Juga kirim notifikasi ke admin
        $this->notifyAdmins($obligation, $daysBefore);
      } catch (\Exception $e) {
        $this->error("Failed to send reminder for obligation #{$obligation->id}: " . $e->getMessage());
        Log::error("SendObligationReminders: Failed to send reminder for obligation #{$obligation->id}: " . $e->getMessage());
      }
    }
  }

  /**
   * Notify admins about upcoming due obligations
   */
  protected function notifyAdmins(ProgramObligation $obligation, int $daysBefore): void
  {
    try {
      $member = $obligation->programAccount->member;
      $memberName = $member?->full_name ?? 'Unknown';
      $memberNumber = $member?->member_number ?? 'N/A';
      $amount = number_format($obligation->remaining_amount, 0, ',', '.');
      $period = $obligation->period_label;
      $dueDate = $obligation->due_date->format('d/m/Y');

      // Get all admin users for this cooperative
      $adminUsers = User::select('id', 'name', 'email', 'cooperative_id')
        ->where('cooperative_id', $obligation->cooperative_id)
        ->whereHas('roles', function ($q) {
          $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
        })
        ->get();

      if ($adminUsers->isEmpty()) {
        return;
      }

      if ($daysBefore === 0) {
        $title = 'Tagihan Jatuh Tempo Hari Ini';
        $body = "Anggota {$memberName} ({$memberNumber}) memiliki tagihan periode {$period} sebesar Rp {$amount} yang jatuh tempo hari ini ({$dueDate})";
        $icon = 'heroicon-o-exclamation-triangle';

        foreach ($adminUsers as $admin) {
          Notification::make()
            ->title($title)
            ->icon($icon)
            ->warning()
            ->body($body)
            ->sendToDatabase($admin, isEventDispatched: true);
        }
      } else {
        $title = "Reminder: Tagihan Jatuh Tempo {$daysBefore} Hari Lagi";
        $body = "Anggota {$memberName} ({$memberNumber}) memiliki tagihan periode {$period} sebesar Rp {$amount} yang akan jatuh tempo dalam {$daysBefore} hari ({$dueDate})";
        $icon = 'heroicon-o-bell';

        foreach ($adminUsers as $admin) {
          Notification::make()
            ->title($title)
            ->icon($icon)
            ->info()
            ->body($body)
            ->sendToDatabase($admin, isEventDispatched: true);
        }
      }
    } catch (\Exception $e) {
      Log::error("SendObligationReminders: Failed to notify admins for obligation #{$obligation->id}: " . $e->getMessage());
    }
  }
}
