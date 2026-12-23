<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Services\OpeningBalanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateOpeningBalance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'journal:generate-opening-balance 
                            {--year= : Tahun baru yang akan dibuat saldo awalnya (default: tahun saat ini, untuk cronjob otomatis akan menggunakan tahun saat ini)}
                            {--cooperative= : ID koperasi tertentu (opsional, jika tidak diisi akan proses semua koperasi)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate jurnal saldo awal tahun baru otomatis dari saldo akhir tahun sebelumnya (31 Desember → 1 Januari)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Laporan menjumlahkan semua jurnal sejak awal, jadi saldo awal tahunan membuat saldo dobel.
        $this->error('Perintah ini dinonaktifkan: saldo tahun lalu sudah terbawa otomatis di laporan.');

        return self::FAILURE;

        // Default: tahun saat ini
        $newYear = $this->option('year') ? (int) $this->option('year') : Carbon::now()->year;
        $cooperativeId = $this->option('cooperative') ? (int) $this->option('cooperative') : null;
        $previousYear = $newYear - 1;

        $this->info("Memulai proses generate saldo awal untuk tahun {$newYear}...");
        $this->info("Saldo akhir tahun sebelumnya: 31 Desember {$previousYear}");
        $this->info("Saldo awal tahun baru: 1 Januari {$newYear}");

        try {
            $service = app(OpeningBalanceService::class);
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
                    // Check if opening balance already exists for this year
                    $existingOpeningBalance = JournalEntry::where('cooperative_id', $cooperative->id)
                        ->where('journal_type', 'opening_balance')
                        ->where('journal_date', Carbon::create($newYear, 1, 1)->format('Y-m-d'))
                        ->where('status', 'posted')
                        ->first();

                    if ($existingOpeningBalance) {
                        $this->warn("  ⚠️  Saldo awal untuk tahun {$newYear} sudah ada ({$existingOpeningBalance->journal_number}). Dilewati.");
                        $skipped++;

                        continue;
                    }

                    // Check if there are posted journals in previous year
                    $postedJournalCount = JournalEntry::where('cooperative_id', $cooperative->id)
                        ->where('status', 'posted')
                        ->whereYear('journal_date', $previousYear)
                        ->count();

                    if ($postedJournalCount === 0) {
                        $this->warn("  ⚠️  Tidak ada jurnal yang sudah di-post untuk tahun {$previousYear}.");
                        $this->line("     - Pastikan ada transaksi jurnal dengan status 'posted' dalam tahun {$previousYear}");
                        $skipped++;

                        continue;
                    }

                    // Generate opening balance
                    try {
                        $journalEntry = $service->generateOpeningBalanceFromPreviousYear(
                            $cooperative->id,
                            $newYear
                        );

                        $detailsCount = $journalEntry->details()->count();
                        $totalDebit = $journalEntry->total_debit;
                        $totalCredit = $journalEntry->total_credit;

                        $this->info('  ✅ Berhasil membuat jurnal saldo awal:');
                        $this->info("     - Jurnal: {$journalEntry->journal_number}");
                        $this->info("     - Tanggal: {$journalEntry->journal_date}");
                        $this->info("     - Total Akun: {$detailsCount} akun");
                        $this->info('     - Total Debit: Rp '.number_format($totalDebit, 0, ',', '.'));
                        $this->info('     - Total Credit: Rp '.number_format($totalCredit, 0, ',', '.'));
                        $this->info('     - Status: DRAFT (silakan review dan posting)');

                        Log::info("GenerateOpeningBalance: Success for cooperative {$cooperative->id} ({$cooperative->name}). Year: {$newYear}, Journal: {$journalEntry->journal_number}");

                        $processed++;
                    } catch (\Exception $e) {
                        $this->error('  ❌ Error saat generate saldo awal: '.$e->getMessage());
                        Log::error("GenerateOpeningBalance: Error generating opening balance for cooperative {$cooperative->id}. Error: ".$e->getMessage());
                        $errors++;

                        continue;
                    }
                } catch (\Exception $e) {
                    $this->error("  ❌ Error untuk koperasi {$cooperative->name}: ".$e->getMessage());
                    Log::error("GenerateOpeningBalance: Error for cooperative {$cooperative->id} ({$cooperative->name}). Year: {$newYear}. Error: ".$e->getMessage());
                    $errors++;
                }
            }

            $this->newLine();
            $this->info('Proses selesai!');
            $this->info("  ✅ Diproses: {$processed} koperasi");
            if ($skipped > 0) {
                $this->warn("  ⚠️  Dilewati: {$skipped} koperasi");
            }
            if ($errors > 0) {
                $this->error("  ❌ Error: {$errors} koperasi");
            }

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Error: '.$e->getMessage());
            Log::error("GenerateOpeningBalance: Fatal error. Year: {$newYear}. Error: ".$e->getMessage());

            return Command::FAILURE;
        }
    }
}
