<?php

namespace App\Console\Commands;

use App\Services\Simkopdes\SimkopdesNationalProductSyncService;
use Illuminate\Console\Command;
use Throwable;

class SimkopdesSyncNationalProducts extends Command
{
    protected $signature = 'simkopdes:sync-national-products
                            {--page=1 : Halaman API (1-based)}
                            {--max-pages= : Jumlah halaman berurutan (default dari config)}
                            {--search= : Filter pencarian API}
                            {--delay= : Jeda ms antar halaman (default dari config)}';

    protected $description = 'Pull & cache SIMKOPDES national product catalog (GET sync-national-product)';

    public function handle(SimkopdesNationalProductSyncService $syncService): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        $page = max(1, (int) $this->option('page'));
        $maxPages = $this->option('max-pages');
        $maxPages = $maxPages !== null && $maxPages !== ''
            ? max(1, (int) $maxPages)
            : max(1, (int) config('simkopdes.national_products.default_max_pages', 1));
        $search = trim((string) $this->option('search'));
        $delayMs = $this->option('delay');
        $delayMs = $delayMs !== null && $delayMs !== ''
            ? max(0, (int) $delayMs)
            : max(0, (int) config('simkopdes.national_products.page_delay_ms', 200));

        try {
            $fallback = $syncService->ensureFallbackProduct();
            $this->line("Fallback product: {$fallback->product_code} — {$fallback->name}");

            $result = $syncService->syncPages($page, $maxPages, $search, $delayMs);

            $this->info(sprintf(
                'Synced %d page(s) starting at page %d — %d product row(s) upserted.',
                $result['pages_synced'],
                $result['started_page'],
                $result['total_upserted'],
            ));

            if (is_array($result['pagination'])) {
                $pagination = $result['pagination'];
                $this->table(
                    ['Metric', 'Value'],
                    [
                        ['current_page', (string) ($pagination['current_page'] ?? '-')],
                        ['last_page', (string) ($pagination['last_page'] ?? '-')],
                        ['per_page', (string) ($pagination['per_page'] ?? '-')],
                        ['total', (string) ($pagination['total'] ?? '-')],
                        ['has_more', isset($pagination['has_more']) ? ($pagination['has_more'] ? 'yes' : 'no') : '-'],
                    ],
                );

                $lastPage = (int) ($pagination['last_page'] ?? 0);
                if ($lastPage > 1000) {
                    $this->warn('Catalog is very large. Prefer --search=keyword and small --max-pages instead of full sync.');
                }
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
