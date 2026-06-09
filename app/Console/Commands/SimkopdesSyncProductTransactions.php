<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesProductTransactionPayloadMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SimkopdesSyncProductTransactions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'simkopdes:sync-product-transactions
                            {nikop? : NIKOP koperasi (kosongkan untuk semua yang punya NIKOP)}
                            {--cooperative= : ID koperasi lokal (alternatif dari nikop)}
                            {--date= : Tanggal periode (Y-m-d). Default: kemarin (cut-off 03:00)}
                            {--from= : Awal rentang periode (Y-m-d). Override --date}
                            {--to= : Akhir rentang periode (Y-m-d). Override --date}
                            {--dry-run : Tampilkan rencana tanpa mengantre outbox}';

    /**
     * @var string
     */
    protected $description = 'Enqueue SIMKOPDES §10 daily product transaction report (POST to merahputih) per cooperative';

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

        $dryRun = (bool) $this->option('dry-run');
        $period = "{$start->toDateString()} s/d {$end->toDateString()}";
        $this->info("Periode: {$period}");

        $totalOutboxes = 0;
        $totalRows = 0;

        foreach ($cooperatives as $cooperative) {
            if (! $cooperative->nik) {
                $this->warn("Skip cooperative #{$cooperative->id}: NIKOP empty.");

                continue;
            }

            $payload = app(SimkopdesProductTransactionPayloadMapper::class)
                ->productTransaction($cooperative, $start, $end);

            $rowCount = is_array($payload['laporan_transaksi'] ?? null)
                ? count($payload['laporan_transaksi'])
                : 0;

            if ($rowCount === 0) {
                $this->line("Skip {$cooperative->name} (NIKOP: {$cooperative->nik}) — tidak ada transaksi.");

                continue;
            }

            if ($dryRun) {
                $this->line("[dry-run] {$cooperative->name} (NIKOP: {$cooperative->nik}) — {$rowCount} produk");
                $totalRows += $rowCount;

                continue;
            }

            $outbox = $outboxService->enqueueProductTransaction($cooperative, $start, $end);
            if (! $outbox) {
                $this->warn("Skip cooperative #{$cooperative->id}: could not enqueue.");

                continue;
            }

            $totalOutboxes++;
            $totalRows += $rowCount;

            $this->line("Queued 1 request, {$rowCount} produk for {$cooperative->name} (NIKOP: {$cooperative->nik})");
        }

        if ($dryRun) {
            $this->info("[dry-run] Total baris produk: {$totalRows}");

            return self::SUCCESS;
        }

        $this->info("Dispatched {$totalOutboxes} outbox job(s) covering {$totalRows} product row(s).");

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
            $end = Carbon::parse($to ?: $from)->startOfDay();

            if ($end->lessThan($start)) {
                [$start, $end] = [$end, $start];
            }

            return [$start, $end];
        }

        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        return [$date, $date->copy()];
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
