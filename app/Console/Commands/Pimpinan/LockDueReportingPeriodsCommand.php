<?php

namespace App\Console\Commands\Pimpinan;

use App\Services\Pimpinan\ReportingPeriodService;
use Illuminate\Console\Command;

class LockDueReportingPeriodsCommand extends Command
{
    protected $signature = 'pimpinan:lock-due-periods';

    protected $description = 'Ambil snapshot dan kunci periode yang masa tenggangnya setelah triwulan berakhir sudah lewat';

    public function handle(ReportingPeriodService $periods): int
    {
        $locked = $periods->lockDue();

        $this->info($locked->isEmpty()
            ? 'Tidak ada periode yang perlu dikunci.'
            : 'Periode dikunci: '.$locked->map->label()->implode(', '));

        return self::SUCCESS;
    }
}
