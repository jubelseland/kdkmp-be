<?php

namespace App\Console\Commands;

use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\SimkopdesOutbox;
use Illuminate\Console\Command;

class SimkopdesProcessOutbox extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simkopdes:process-outbox {--limit=100}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch pending SIMKOPDES outbox items to the queue';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        $limit = (int) $this->option('limit');

        $items = SimkopdesOutbox::query()
            ->whereIn('status', ['pending', 'failed'])
            ->where(function ($q) {
                $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'status', 'endpoint', 'attempts']);

        foreach ($items as $item) {
            ProcessSimkopdesOutbox::dispatch($item->id);
        }

        $this->info("Dispatched {$items->count()} outbox item(s).");

        return self::SUCCESS;
    }
}
