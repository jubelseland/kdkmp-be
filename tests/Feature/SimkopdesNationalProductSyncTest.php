<?php

use App\Models\SimkopdesNationalProduct;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesNationalProductSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.base_url' => 'https://dev.api.merahputih.kop.id',
        'simkopdes.customer_identification_number' => 'CIN-TEST',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:token:'.uniqid(),
        'simkopdes.endpoints.technology_provider_member_auth' => '/api/technology-provider-member/auth',
        'simkopdes.endpoints.sync_national_product' => '/api/technology-provider-member/sync-national-product',
        'simkopdes.fallback_unmapped_product_code' => 'SKU999999999',
        'simkopdes.fallback_unmapped_product_name' => 'BARANG LAINNYA',
        'simkopdes.national_products.default_max_pages' => 1,
        'simkopdes.national_products.page_delay_ms' => 0,
    ]);

    Cache::forget(config('simkopdes.auth.token_cache_key'));
});

function fakeNationalProductApiResponse(array $products, array $pagination): void
{
    $crypto = SimkopdesCrypto::fromConfig();
    $encrypted = $crypto->encryptString(json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]');

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'test-token',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/sync-national-product*' => Http::response([
            'message' => 'National product sync successful',
            'status' => 200,
            'data' => $encrypted,
            'pagination' => $pagination,
        ], 200),
    ]);
}

it('upserts national products from encrypted api response', function (): void {
    fakeNationalProductApiResponse([
        [
            'kode_produk' => 'SKU63312C76F609',
            'nama_produk' => '007 TERASI UDANG 15 100G',
            'barcode_produk' => null,
        ],
        [
            'kode_produk' => 'SKUA6536494EFF8',
            'nama_produk' => '007 TERASI UDANG 15 10G',
            'barcode_produk' => '8998866109864',
        ],
    ], [
        'current_page' => 1,
        'last_page' => 2,
        'per_page' => 100,
        'total' => 150,
        'has_more' => true,
    ]);

    $service = app(SimkopdesNationalProductSyncService::class);
    $result = $service->syncPage(1, '');

    expect($result['upserted'])->toBe(2)
        ->and($result['pagination']['last_page'])->toBe(2);

    expect(SimkopdesNationalProduct::query()->where('product_code', 'SKU63312C76F609')->value('name'))
        ->toBe('007 TERASI UDANG 15 100G');

    expect(SimkopdesNationalProduct::query()->where('product_code', 'SKUA6536494EFF8')->value('barcode'))
        ->toBe('8998866109864');
});

it('ensures fallback BARANG LAINNYA product exists', function (): void {
    fakeNationalProductApiResponse([], [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => 100,
        'total' => 0,
        'has_more' => false,
    ]);

    $service = app(SimkopdesNationalProductSyncService::class);
    $fallback = $service->ensureFallbackProduct();

    expect($fallback->product_code)->toBe('SKU999999999')
        ->and($fallback->name)->toBe('BARANG LAINNYA');

    $service->syncPage(1);

    expect(SimkopdesNationalProduct::query()->where('product_code', 'SKU999999999')->exists())->toBeTrue();
});

it('syncs multiple pages when max-pages is greater than one', function (): void {
    $crypto = SimkopdesCrypto::fromConfig();

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'test-token',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/sync-national-product*' => function ($request) use ($crypto) {
            $page = (int) $request->data()['page'];

            $products = $page === 1
                ? [['kode_produk' => 'SKU-PAGE-1', 'nama_produk' => 'Produk Halaman 1', 'barcode_produk' => null]]
                : [['kode_produk' => 'SKU-PAGE-2', 'nama_produk' => 'Produk Halaman 2', 'barcode_produk' => null]];

            return Http::response([
                'message' => 'ok',
                'data' => $crypto->encryptString(json_encode($products) ?: '[]'),
                'pagination' => [
                    'current_page' => $page,
                    'last_page' => 2,
                    'per_page' => 1,
                    'total' => 2,
                    'has_more' => $page < 2,
                ],
            ], 200);
        },
    ]);

    $result = app(SimkopdesNationalProductSyncService::class)->syncPages(1, 2, '', 0);

    expect($result['pages_synced'])->toBe(2)
        ->and($result['total_upserted'])->toBe(2);

    expect(SimkopdesNationalProduct::query()->pluck('product_code')->all())
        ->toContain('SKU-PAGE-1', 'SKU-PAGE-2');
});

it('runs sync national products artisan command', function (): void {
    fakeNationalProductApiResponse([
        [
            'kode_produk' => 'SKU-ARTISAN',
            'nama_produk' => 'Produk Artisan',
            'barcode_produk' => null,
        ],
    ], [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => 100,
        'total' => 1,
        'has_more' => false,
    ]);

    Artisan::call('simkopdes:sync-national-products', [
        '--page' => 1,
        '--max-pages' => 1,
    ]);

    expect(Artisan::output())->toContain('1 product row(s) upserted');

    expect(SimkopdesNationalProduct::query()->where('product_code', 'SKU-ARTISAN')->exists())->toBeTrue();
});

it('updates existing product on re-sync', function (): void {
    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-UPDATE',
        'name' => 'Nama Lama',
        'barcode' => null,
    ]);

    fakeNationalProductApiResponse([
        [
            'kode_produk' => 'SKU-UPDATE',
            'nama_produk' => 'Nama Baru Dari Pusat',
            'barcode_produk' => '1234567890123',
        ],
    ], [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => 100,
        'total' => 1,
        'has_more' => false,
    ]);

    app(SimkopdesNationalProductSyncService::class)->syncPage(1);

    $product = SimkopdesNationalProduct::query()->where('product_code', 'SKU-UPDATE')->first();

    expect($product?->name)->toBe('Nama Baru Dari Pusat')
        ->and($product?->barcode)->toBe('1234567890123');
});
