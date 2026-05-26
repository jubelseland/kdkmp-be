<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class SimkopdesSyncInitialActivationMembers extends Command
{
    /**
     * @var string
     */
    protected $signature = 'simkopdes:sync-initial-activation-members
                            {nikop? : NIKOP koperasi (kosongkan untuk semua yang punya NIK)}
                            {--cooperative= : ID koperasi lokal (alternatif dari nikop)}
                            {--chunk= : Jumlah anggota per request (default dari config)}
                            {--dry-run : Tampilkan rencana tanpa mengantre outbox}';

    /**
     * @var string
     */
    protected $description = 'Enqueue SIMKOPDES §8 bulk initial member activation (POST to merahputih) per cooperative';

    public function handle(SimkopdesOutboxService $outboxService): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        $chunkSize = $this->option('chunk') !== null
            ? max(1, (int) $this->option('chunk'))
            : null;

        $cooperatives = $this->resolveCooperatives();
        if ($cooperatives->isEmpty()) {
            $this->warn('No cooperatives found.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $totalOutboxes = 0;
        $totalMembers = 0;

        foreach ($cooperatives as $cooperative) {
            if (! $cooperative->nik) {
                $this->warn("Skip cooperative #{$cooperative->id}: NIKOP empty.");

                continue;
            }

            if ($dryRun) {
                $count = $this->countEligibleMembers($cooperative);
                $chunks = $chunkSize ?? (int) config('simkopdes.initial_activation_members.chunk_size', 50);
                $batchCount = $count > 0 ? (int) ceil($count / max(1, $chunks)) : 0;
                $this->line("[dry-run] {$cooperative->name} (NIKOP: {$cooperative->nik}) — {$count} anggota, {$batchCount} request(s)");
                $totalMembers += $count;

                continue;
            }

            $outboxes = $outboxService->enqueueInitialActivationMembers($cooperative, $chunkSize);
            if ($outboxes->isEmpty()) {
                $this->warn("Skip cooperative #{$cooperative->id}: no eligible members or could not enqueue.");

                continue;
            }

            $memberCount = $outboxes->sum(
                fn ($outbox) => count(is_array($outbox->payload_json['anggota'] ?? null) ? $outbox->payload_json['anggota'] : []),
            );

            $totalOutboxes += $outboxes->count();
            $totalMembers += $memberCount;

            $this->line("Queued {$outboxes->count()} request(s), {$memberCount} member(s) for {$cooperative->name} (NIKOP: {$cooperative->nik})");
        }

        if ($dryRun) {
            $this->info("[dry-run] Total eligible members: {$totalMembers}");

            return self::SUCCESS;
        }

        $this->info("Dispatched {$totalOutboxes} outbox job(s) covering {$totalMembers} member row(s).");

        return self::SUCCESS;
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

    private function countEligibleMembers(Cooperative $cooperative): int
    {
        $statuses = (array) config('simkopdes.initial_activation_members.statuses', ['active']);

        return (int) $cooperative->members()
            ->whereNotNull('nik')
            ->where('nik', '!=', '')
            ->when($statuses !== [], fn ($query) => $query->whereIn('membership_status', $statuses))
            ->count();
    }
}
