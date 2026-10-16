<?php

namespace App\Console\Commands\Pimpinan;

use App\Services\Pimpinan\ReportingPeriodService;
use Illuminate\Console\Command;

class GenerateReportingPeriodsCommand extends Command
{
    protected $signature = 'pimpinan:generate-reporting-periods';

    protected $description = 'Buat periode triwulan otomatis (dari tahun awal konfigurasi sampai triwulan berikutnya)';

    public function handle(ReportingPeriodService $periods): int
    {
        $created = $periods->generate();

        $this->info($created->isEmpty()
            ? 'Semua periode sudah ada.'
            : 'Periode dibuat: '.$created->map->label()->implode(', '));

        return self::SUCCESS;
    }
}
