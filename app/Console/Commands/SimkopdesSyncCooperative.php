<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class SimkopdesSyncCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simkopdes:sync-cooperative
                            {nikop? : NIKOP koperasi (kosongkan untuk semua yang punya NIK)}
                            {--cooperative= : ID koperasi lokal (alternatif dari nikop)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enqueue SIMKOPDES cooperative sync (GET by NIKOP) for one or all cooperatives';

    /**
     * Execute the console command.
     */
    public function handle(SimkopdesOutboxService $outboxService): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        $cooperatives = $this->resolveCooperatives();
        if ($cooperatives->isEmpty()) {
            $this->warn('No cooperatives found to sync.');

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($cooperatives as $cooperative) {
            if (! $cooperative->nik) {
                $this->warn("Skip cooperative #{$cooperative->id}: NIKOP empty.");

                continue;
            }

            $outbox = $outboxService->enqueueCooperativeSync($cooperative);
            if (! $outbox) {
                $this->warn("Skip cooperative #{$cooperative->id}: could not enqueue.");

                continue;
            }

            $count++;
            $this->line("Queued sync for {$cooperative->name} (NIKOP: {$cooperative->nik})");
        }

        $this->info("Dispatched {$count} sync job(s).");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Cooperative>
     */
    private function resolveCooperatives()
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
