<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SimkopdesSyncFinancialReport extends Command
{
    /**
     * @var string
     */
    protected $signature = 'simkopdes:sync-financial-report
                            {nikop? : NIKOP koperasi (kosongkan untuk semua yang punya NIKOP)}
                            {--cooperative= : ID koperasi lokal (alternatif dari nikop)}
                            {--quarter= : Kuartal 1-4. Default: kuartal yang baru selesai}
                            {--year= : Tahun periode. Default: tahun berjalan (atau tahun lalu untuk kuartal 4)}
                            {--annual : Kirim periode tahunan (1 Jan - 31 Des)}
                            {--from= : Awal periode (Y-m-d). Override quarter/annual}
                            {--to= : Akhir periode (Y-m-d). Override quarter/annual}
                            {--dry-run : Tampilkan rencana tanpa mengantre outbox}';

    /**
     * @var string
     */
    protected $description = 'Enqueue SIMKOPDES §7 financial report (POST to merahputih) per cooperative (kuartalan/tahunan)';

    public function handle(SimkopdesOutboxService $outboxService): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        [$start, $end] = $this->resolvePeriod();

        $cooperatives = $this->resolveCooperatives();
        if ($cooperatives->isEmpty()) {
            $this->warn('No cooperatives found.');

            return self::SUCCESS;
        }

        $this->info("Periode: {$start->toDateString()} s/d {$end->toDateString()}");

        $dryRun = (bool) $this->option('dry-run');
        $totalOutboxes = 0;

        foreach ($cooperatives as $cooperative) {
            if (! $cooperative->nik) {
                $this->warn("Skip cooperative #{$cooperative->id}: NIKOP empty.");

                continue;
            }

            if ($dryRun) {
                $this->line("[dry-run] {$cooperative->name} (NIKOP: {$cooperative->nik}) — siap kirim laporan keuangan");

                continue;
            }

            $outbox = $outboxService->enqueueFinancialReport($cooperative, $start, $end);
            if (! $outbox) {
                $this->warn("Skip cooperative #{$cooperative->id}: could not enqueue.");

                continue;
            }

            $totalOutboxes++;
            $this->line("Queued 1 financial report for {$cooperative->name} (NIKOP: {$cooperative->nik})");
        }

        if ($dryRun) {
            return self::SUCCESS;
        }

        $this->info("Dispatched {$totalOutboxes} outbox job(s).");

        return self::SUCCESS;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolvePeriod(): array
    {
        $from = $this->option('from');
        $to = $this->option('to');

        if ($from || $to) {
            $start = Carbon::parse($from ?: $to)->startOfDay();
            $end = Carbon::parse($to ?: $from)->endOfDay();

            if ($end->lessThan($start)) {
                [$start, $end] = [$end, $start];
            }

            return [$start->startOfDay(), $end->startOfDay()];
        }

        if ((bool) $this->option('annual')) {
            $year = (int) ($this->option('year') ?: now()->year);

            return [
                Carbon::create($year, 1, 1)->startOfDay(),
                Carbon::create($year, 12, 31)->startOfDay(),
            ];
        }

        [$quarter, $year] = $this->resolveQuarter();

        $startMonth = ($quarter - 1) * 3 + 1;
        $start = Carbon::create($year, $startMonth, 1)->startOfDay();
        $end = $start->copy()->addMonths(3)->subDay()->startOfDay();

        return [$start, $end];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveQuarter(): array
    {
        if ($this->option('quarter')) {
            $quarter = max(1, min(4, (int) $this->option('quarter')));
            $year = (int) ($this->option('year') ?: now()->year);

            return [$quarter, $year];
        }

        // Default: kuartal yang baru selesai (berdasarkan tanggal hari ini).
        $now = now();
        $currentQuarter = (int) ceil($now->month / 3);

        $quarter = $currentQuarter - 1;
        $year = (int) ($this->option('year') ?: $now->year);

        if ($quarter < 1) {
            $quarter = 4;
            $year--;
        }

        return [$quarter, $year];
    }

    /**
     * @return Collection<int, Cooperative>
     */
    private function resolveCooperatives(): Collection
    {
        $cooperativeId = $this->option('cooperative');
        if ($cooperativeId) {
            $cooperative = Cooperative::query()->find($cooperativeId);
            if (! $cooperative) {
                $this->error("Cooperative not found: {$cooperativeId}");

                return collect();
            }

            return collect([$cooperative]);
        }

        $nikop = $this->argument('nikop');
        if ($nikop) {
            $cooperative = Cooperative::query()->where('nik', $nikop)->first();
            if (! $cooperative) {
                $this->error("Cooperative with NIKOP {$nikop} not found locally.");

                return collect();
            }

            return collect([$cooperative]);
        }

        return Cooperative::query()
            ->whereNotNull('nik')
            ->where('nik', '!=', '')
            ->orderBy('id')
            ->get();
    }
}
