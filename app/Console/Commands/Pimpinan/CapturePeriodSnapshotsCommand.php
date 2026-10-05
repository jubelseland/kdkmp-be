<?php

namespace App\Console\Commands\Pimpinan;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use App\Services\Pimpinan\PeriodSnapshotService;
use Illuminate\Console\Command;

class CapturePeriodSnapshotsCommand extends Command
{
    protected $signature = 'pimpinan:capture-period-snapshots
                            {period? : ID reporting_periods}
                            {--lock : Kunci periode setelah snapshot berhasil}';

    protected $description = 'Ambil snapshot angka KDKMP untuk satu periode triwulan (portal pimpinan)';

    public function handle(PeriodSnapshotService $snapshots): int
    {
        $period = $this->resolvePeriod();

        if ($period === null) {
            $this->error('Periode tidak ditemukan. Berikan ID atau pastikan ada periode terbuka.');

            return self::FAILURE;
        }

        $this->info('Mengambil snapshot untuk '.$period->label().'...');

        $count = $snapshots->capture($period);

        $this->info("Berhasil menulis {$count} baris snapshot.");

        if ($this->option('lock')) {
            $period->update(['status' => ReportingPeriodStatus::Locked->value]);
            $this->info('Periode dikunci.');
        }

        return self::SUCCESS;
    }

    private function resolvePeriod(): ?ReportingPeriod
    {
        $periodId = $this->argument('period');

        if (filled($periodId)) {
            return ReportingPeriod::query()->find((int) $periodId);
        }

        return ReportingPeriod::resolveDefault();
    }
}
