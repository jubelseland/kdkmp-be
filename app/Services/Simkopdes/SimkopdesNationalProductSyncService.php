<?php

namespace App\Services\Simkopdes;

use App\Contracts\SimkopdesHttpClientInterface;
use App\Models\SimkopdesNationalProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

final class SimkopdesNationalProductSyncService
{
    public function __construct(
        private readonly SimkopdesHttpClientInterface $httpClient,
        private readonly SimkopdesResponseDecoder $decoder,
    ) {}

    /**
     * Fetch matching pages from SIMKOPDES API and upsert into local cache (for form live search).
     */
    public function syncSearchFromApi(string $search): void
    {
        if (! (bool) config('simkopdes.enabled')) {
            return;
        }

        if (! (bool) config('simkopdes.national_products.live_search_enabled', true)) {
            return;
        }

        $search = trim($search);
        $minChars = max(1, (int) config('simkopdes.national_products.live_search_min_chars', 2));

        if (mb_strlen($search) < $minChars) {
            return;
        }

        $cacheKey = 'simkopdes:national-product-search:'.md5(mb_strtolower($search));
        $cacheMinutes = max(1, (int) config('simkopdes.national_products.live_search_cache_minutes', 10));

        if (Cache::has($cacheKey)) {
            return;
        }

        try {
            $maxPages = max(1, (int) config('simkopdes.national_products.live_search_max_pages', 2));
            $this->syncPages(1, $maxPages, $search, 0);
            Cache::put($cacheKey, true, now()->addMinutes($cacheMinutes));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function ensureFallbackProduct(): SimkopdesNationalProduct
    {
        $code = (string) config('simkopdes.fallback_unmapped_product_code');
        $name = (string) config('simkopdes.fallback_unmapped_product_name');

        return SimkopdesNationalProduct::query()->updateOrCreate(
            ['product_code' => $code],
            [
                'name' => $name,
                'barcode' => null,
                'synced_from_simkopdes_at' => now(),
            ],
        );
    }

    /**
     * @return array{
     *     page: int,
     *     upserted: int,
     *     pagination: array<string, mixed>|null
     * }
     */
    public function syncPage(int $page = 1, string $search = ''): array
    {
        $this->ensureFallbackProduct();

        $response = $this->fetchPage($page, $search);
        $items = $this->extractProducts(
            $this->decoder->decodeDataField($response, SimkopdesCrypto::fromConfig()) ?? [],
        );

        $upserted = $this->upsertProducts($items);

        return [
            'page' => $page,
            'upserted' => $upserted,
            'pagination' => $this->extractPagination($response),
        ];
    }

    /**
     * @return array{
     *     pages_synced: int,
     *     total_upserted: int,
     *     started_page: int,
     *     last_page: int|null,
     *     pagination: array<string, mixed>|null
     * }
     */
    public function syncPages(int $startPage = 1, int $maxPages = 1, string $search = '', int $delayMs = 0): array
    {
        if ($startPage < 1) {
            throw new RuntimeException('Start page must be >= 1.');
        }

        if ($maxPages < 1) {
            throw new RuntimeException('Max pages must be >= 1.');
        }

        $pagesSynced = 0;
        $totalUpserted = 0;
        $currentPage = $startPage;
        $lastPagination = null;

        for ($i = 0; $i < $maxPages; $i++) {
            $result = $this->syncPage($currentPage, $search);
            $pagesSynced++;
            $totalUpserted += $result['upserted'];
            $lastPagination = $result['pagination'];

            $lastPage = (int) ($lastPagination['last_page'] ?? $currentPage);
            if ($currentPage >= $lastPage) {
                break;
            }

            $currentPage++;

            if ($delayMs > 0 && $i < $maxPages - 1) {
                usleep($delayMs * 1000);
            }
        }

        return [
            'pages_synced' => $pagesSynced,
            'total_upserted' => $totalUpserted,
            'started_page' => $startPage,
            'last_page' => $lastPagination !== null ? (int) ($lastPagination['current_page'] ?? $startPage) : null,
            'pagination' => $lastPagination,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchPage(int $page, string $search): array
    {
        $endpoint = (string) config('simkopdes.endpoints.sync_national_product');
        if ($endpoint === '') {
            throw new RuntimeException('Simkopdes endpoint sync_national_product is not configured.');
        }

        $query = [
            'page' => $page,
            'search' => $search,
        ];

        return $this->httpClient->get($endpoint, $query)['json'];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    private function extractPagination(array $response): ?array
    {
        $pagination = $response['pagination'] ?? null;

        return is_array($pagination) ? $pagination : null;
    }

    /**
     * @param  array<mixed>  $decoded
     * @return list<array<string, mixed>>
     */
    private function extractProducts(array $decoded): array
    {
        if (array_is_list($decoded)) {
            /** @var list<array<string, mixed>> */
            return array_values(array_filter($decoded, fn (mixed $item): bool => is_array($item)));
        }

        if (isset($decoded['data']) && is_array($decoded['data']) && array_is_list($decoded['data'])) {
            /** @var list<array<string, mixed>> */
            return array_values(array_filter($decoded['data'], fn (mixed $item): bool => is_array($item)));
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function upsertProducts(array $items): int
    {
        if ($items === []) {
            return 0;
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($items as $item) {
            $code = $this->stringOrNull($item['kode_produk'] ?? null);
            $name = $this->stringOrNull($item['nama_produk'] ?? null);

            if ($code === null || $name === null) {
                continue;
            }

            $rows[] = [
                'product_code' => $code,
                'name' => $name,
                'barcode' => $this->stringOrNull($item['barcode_produk'] ?? null),
                'synced_from_simkopdes_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        SimkopdesNationalProduct::query()->upsert(
            $rows,
            ['product_code'],
            ['name', 'barcode', 'synced_from_simkopdes_at', 'updated_at'],
        );

        return count($rows);
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
