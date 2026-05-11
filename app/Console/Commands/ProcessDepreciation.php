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
    protected $signature = 'depreciation:process
        {--cooperative= : ID koperasi tertentu (opsional)}
        {--mode= : Mode proses (today|previous-month), dipakai jika tidak ada periode khusus. Default: today}
        {--month= : Bulan 1-12; wajib berpasangan dengan --year}
        {--year= : Tahun empat digit; wajib berpasangan dengan --month}
        {--period-start= : Awal rentang YYYY-MM (inklusif; pasangkan dengan --period-end)}
        {--period-end= : Akhir rentang YYYY-MM (inklusif)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Proses penyusutan: mode today/previous-month, atau periode tunggal (--month/--year), atau rentang bulan (--period-start/--period-end) untuk mengejar bulan terlewat';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Memulai proses penyusutan aset tetap...');

        $cooperativeId = $this->option('cooperative') ? (int) $this->option('cooperative') : null;

        try {
            $periodStart = $this->option('period-start');
            $periodEnd = $this->option('period-end');
            $monthOpt = $this->option('month');
            $yearOpt = $this->option('year');

            if (($periodStart !== null && $periodStart !== '') || ($periodEnd !== null && $periodEnd !== '')) {
                if ($periodStart === null || $periodStart === '' || $periodEnd === null || $periodEnd === '') {
                    $this->error('Opsi --period-start dan --period-end harus digunakan bersamaan (format YYYY-MM).');

                    return Command::FAILURE;
                }

                if (($monthOpt !== null && $monthOpt !== '') || ($yearOpt !== null && $yearOpt !== '')) {
                    $this->error('Jangan gabungkan --period-start/--period-end dengan --month/--year.');

                    return Command::FAILURE;
                }

                return $this->handlePeriodRange($periodStart, $periodEnd, $cooperativeId);
            }

            if (($monthOpt !== null && $monthOpt !== '') || ($yearOpt !== null && $yearOpt !== '')) {
                if ($monthOpt === null || $monthOpt === '' || $yearOpt === null || $yearOpt === '') {
                    $this->error('Opsi --month dan --year harus digunakan bersamaan.');

                    return Command::FAILURE;
                }

                return $this->handleSinglePeriod((int) $monthOpt, (int) $yearOpt, $cooperativeId);
            }

            $mode = $this->option('mode') ?: 'today';

            if ($mode === 'previous-month') {
                $this->info('Mode: Proses penyusutan untuk bulan sebelumnya');
                $result = DepreciationService::processDepreciationForPreviousMonth($cooperativeId);
            } else {
                $this->info('Mode: Proses penyusutan berdasarkan tanggal hari ini');
                $result = DepreciationService::processDepreciationForToday($cooperativeId);
            }

            $this->printSummary($result, "Mode: {$mode}");

            Log::info("ProcessDepreciation: Completed. Mode: {$mode}, Processed: {$result['processed']}, Skipped: {$result['skipped']}, Errors: {$result['errors']}");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Error: '.$e->getMessage());
            Log::error('ProcessDepreciation: Error - '.$e->getMessage());

            return Command::FAILURE;
        }
    }

    /**
     * @return array{processed: int, skipped: int, errors: int}
     */
    protected function handleSinglePeriod(int $month, int $year, ?int $cooperativeId): int
    {
        if ($month < 1 || $month > 12) {
            $this->error('Bulan harus antara 1 dan 12.');

            return Command::FAILURE;
        }

        if ($year < 1900 || $year > 2100) {
            $this->error('Tahun tidak valid.');

            return Command::FAILURE;
        }

        $this->info("Mode: Periode tunggal {$month}/{$year}");
        $result = DepreciationService::processDepreciationForAllAssets($month, $year, $cooperativeId);
        $this->printSummary($result, "Periode {$month}/{$year}");

        Log::info("ProcessDepreciation: Completed single period {$month}/{$year}. Processed: {$result['processed']}, Skipped: {$result['skipped']}, Errors: {$result['errors']}");

        return Command::SUCCESS;
    }

    protected function handlePeriodRange(string $periodStart, string $periodEnd, ?int $cooperativeId): int
    {
        try {
            $totals = DepreciationService::processDepreciationForPeriodRange($periodStart, $periodEnd, $cooperativeId);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return Command::FAILURE;
        }

        $this->info('Mode: Rentang periode (inklusif)');

        $this->newLine();
        $this->info('Ringkasan rentang:');
        $this->printSummary([
            'processed' => $totals['processed'],
            'skipped' => $totals['skipped'],
            'errors' => $totals['errors'],
        ], 'Total rentang ('.$totals['month_count'].' bulan)');

        Log::info('ProcessDepreciation: Completed period range. Processed: '.$totals['processed'].', Skipped: '.$totals['skipped'].', Errors: '.$totals['errors']);

        return Command::SUCCESS;
    }

    /**
     * @param  array{processed: int, skipped: int, errors: int}  $result
     */
    protected function printSummary(array $result, string $contextLabel): void
    {
        $this->info('Proses penyusutan selesai! ('.$contextLabel.')');
        $this->info("  - Diproses: {$result['processed']} aset");
        $this->info("  - Dilewati: {$result['skipped']} aset (sudah ada entry / tidak memenuhi syarat)");

        if ($result['errors'] > 0) {
            $this->warn("  - Error: {$result['errors']} aset");
        }
    }
}
