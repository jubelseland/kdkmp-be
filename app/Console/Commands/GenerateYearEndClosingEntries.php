<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\JournalEntryService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateYearEndClosingEntries extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'journal:generate-closing-entries 
                            {--year= : Tahun yang akan ditutup (default: tahun sebelumnya)}
                            {--cooperative= : ID koperasi tertentu (opsional, jika tidak diisi akan proses semua koperasi)}';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Generate jurnal penutup otomatis untuk tutup buku akhir tahun (31 Desember)';

  /**
   * Execute the console command.
   */
  public function handle()
  {
    // Default: tahun saat ini (jika dijalankan pada 31 Desember, akan membuat jurnal penutup untuk tahun yang sedang berjalan)
    $year = $this->option('year') ? (int) $this->option('year') : Carbon::now()->year;
    $cooperativeId = $this->option('cooperative') ? (int) $this->option('cooperative') : null;

    $this->info("Memulai proses generate jurnal penutup untuk tahun {$year}...");

    $startDate = Carbon::create($year, 1, 1)->format('Y-m-d');
    $endDate = Carbon::create($year, 12, 31)->format('Y-m-d');

    $this->info("Periode: {$startDate} s/d {$endDate}");

    try {
      $service = new JournalEntryService();
      $processed = 0;
      $skipped = 0;
      $errors = 0;

      // Get cooperatives to process
      $cooperatives = $cooperativeId
        ? Cooperative::where('id', $cooperativeId)->get()
        : Cooperative::all();

      if ($cooperatives->isEmpty()) {
        $this->warn('Tidak ada koperasi yang ditemukan.');
        return Command::FAILURE;
      }

      foreach ($cooperatives as $cooperative) {
        $this->info("Memproses koperasi: {$cooperative->name} (ID: {$cooperative->id})");

        try {
          // Check if closing entries already exist for this year
          $existingEntries = \App\Models\JournalEntry::where('cooperative_id', $cooperative->id)
            ->where('journal_type', 'closing')
            ->whereBetween('journal_date', [$startDate, $endDate])
            ->count();

          if ($existingEntries > 0) {
            $this->warn("  ⚠️  Jurnal penutup untuk tahun {$year} sudah ada ({$existingEntries} jurnal). Dilewati.");
            $skipped++;
            continue;
          }

          // Cek dulu apakah ada transaksi posted dalam periode ini
          $postedJournalCount = \App\Models\JournalEntry::where('cooperative_id', $cooperative->id)
            ->where('status', 'posted')
            ->whereBetween('journal_date', [$startDate, $endDate])
            ->count();

          if ($postedJournalCount === 0) {
            $this->warn("  ⚠️  Tidak ada jurnal yang sudah di-post untuk periode ini.");
            $this->line("     - Pastikan ada transaksi jurnal dengan status 'posted' dalam periode {$startDate} s/d {$endDate}");
            $skipped++;
            continue;
          }

          // Generate closing entries
          try {
            $result = $service->generateClosingEntries(
              $cooperative->id,
              $startDate,
              $endDate
            );

            $journalCount = count($result['journals']);
            $shuAmount = $result['shu_amount'];
            $totalRevenue = $result['total_revenue'] ?? 0;
            $totalCogs = $result['total_cogs'] ?? 0;
            $totalExpense = $result['total_expense'] ?? 0;

            if ($journalCount === 0) {
              $this->warn("  ⚠️  Tidak ada jurnal penutup yang dibuat.");
              $this->line("     - Total Pendapatan: Rp " . number_format($totalRevenue, 0, ',', '.'));
              $this->line("     - Total HPP: Rp " . number_format($totalCogs, 0, ',', '.'));
              $this->line("     - Total Beban: Rp " . number_format($totalExpense, 0, ',', '.'));
              $this->line("     - Kemungkinan: Tidak ada akun Pendapatan/HPP/Beban dengan saldo dalam periode ini");
              $this->line("     - Pastikan ada transaksi yang menggunakan akun dengan category 'Pendapatan', 'HPP', atau 'Beban'");
              $skipped++;
              continue;
            }
          } catch (\Exception $e) {
            $this->error("  ❌ Error saat generate jurnal penutup: " . $e->getMessage());
            Log::error("GenerateYearEndClosingEntries: Error generating closing entries for cooperative {$cooperative->id}. Error: " . $e->getMessage());
            $errors++;
            continue;
          }

          $journalNumbers = collect($result['journals'])->pluck('journal_number')->implode(', ');

          $this->info("  ✅ Berhasil membuat {$journalCount} jurnal penutup:");
          $this->info("     - Jurnal: {$journalNumbers}");
          $this->info("     - SHU: Rp " . number_format($shuAmount, 0, ',', '.'));
          $this->info("     - Status: DRAFT (silakan review dan posting)");

          Log::info("GenerateYearEndClosingEntries: Success for cooperative {$cooperative->id} ({$cooperative->name}). Year: {$year}, Journals: {$journalCount}, SHU: {$shuAmount}");

          $processed++;
        } catch (\Exception $e) {
          $this->error("  ❌ Error untuk koperasi {$cooperative->name}: " . $e->getMessage());
          Log::error("GenerateYearEndClosingEntries: Error for cooperative {$cooperative->id} ({$cooperative->name}). Year: {$year}. Error: " . $e->getMessage());
          $errors++;
        }
      }

      $this->newLine();
      $this->info("Proses selesai!");
      $this->info("  ✅ Diproses: {$processed} koperasi");
      if ($skipped > 0) {
        $this->warn("  ⚠️  Dilewati: {$skipped} koperasi");
      }
      if ($errors > 0) {
        $this->error("  ❌ Error: {$errors} koperasi");
      }

      return Command::SUCCESS;
    } catch (\Exception $e) {
      $this->error("Error: " . $e->getMessage());
      Log::error("GenerateYearEndClosingEntries: Fatal error. Year: {$year}. Error: " . $e->getMessage());
      return Command::FAILURE;
    }
  }
}
