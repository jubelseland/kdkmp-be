<?php

namespace App\Console\Commands;

use App\Services\DepreciationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessDepreciation extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'depreciation:process {--cooperative= : ID koperasi tertentu (opsional)} {--mode= : Mode proses (today|previous-month). Default: today}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Proses penyusutan aset tetap (mode: today = berdasarkan tanggal hari ini, previous-month = bulan sebelumnya)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Memulai proses penyusutan aset tetap...');

        $cooperativeId = $this->option('cooperative') ? (int) $this->option('cooperative') : null;
        $mode = $this->option('mode') ?: 'today';

        try {
            if ($mode === 'previous-month') {
                // Mode lama: proses bulan sebelumnya
                $this->info('Mode: Proses penyusutan untuk bulan sebelumnya');
                $result = DepreciationService::processDepreciationForPreviousMonth($cooperativeId);
            } else {
                // Mode baru: proses berdasarkan tanggal hari ini
                $this->info('Mode: Proses penyusutan berdasarkan tanggal hari ini');
                $result = DepreciationService::processDepreciationForToday($cooperativeId);
            }

            $this->info("Proses penyusutan selesai!");
            $this->info("  - Diproses: {$result['processed']} aset");
            $this->info("  - Dilewati: {$result['skipped']} aset (sudah ada entry)");

            if ($result['errors'] > 0) {
                $this->warn("  - Error: {$result['errors']} aset");
            }

            Log::info("ProcessDepreciation: Completed. Mode: {$mode}, Processed: {$result['processed']}, Skipped: {$result['skipped']}, Errors: {$result['errors']}");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error: " . $e->getMessage());
            Log::error("ProcessDepreciation: Error - " . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
