<?php

namespace App\Console\Commands;

use App\Models\ProgramObligation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UpdateOverdueObligations extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'program:update-overdue-obligations';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Update status obligations yang sudah lewat due date menjadi overdue';

  /**
   * Execute the console command.
   */
  public function handle()
  {
    $this->info('Memulai update status overdue obligations...');

    $today = now()->startOfDay();

    // Cari obligations yang:
    // 1. Status masih pending (belum dibayar)
    // 2. Due date sudah lewat
    // 3. Belum lunas (remaining_amount > 0)
    $overdueObligations = ProgramObligation::where('status', 'pending')
      ->whereDate('due_date', '<', $today)
      ->where('remaining_amount', '>', 0)
      ->with(['programAccount.member'])
      ->get();

    $count = 0;

    foreach ($overdueObligations as $obligation) {
      try {
        $obligation->update([
          'status' => 'overdue',
        ]);

        $count++;
        $this->line("Updated obligation #{$obligation->id} - {$obligation->period_label} (Account: {$obligation->programAccount->account_number})");

        Log::info("UpdateOverdueObligations: Updated obligation #{$obligation->id} to overdue");
      } catch (\Exception $e) {
        $this->error("Failed to update obligation #{$obligation->id}: " . $e->getMessage());
        Log::error("UpdateOverdueObligations: Failed to update obligation #{$obligation->id}: " . $e->getMessage());
      }
    }

    $this->info("Selesai! Total {$count} obligations diupdate menjadi overdue.");

    if ($count > 0) {
      Log::info("UpdateOverdueObligations: Successfully updated {$count} obligations to overdue status");
    }

    return Command::SUCCESS;
  }
}
