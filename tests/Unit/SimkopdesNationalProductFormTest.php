<?php

use App\Models\SimkopdesNationalProduct;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Support\SimkopdesNationalProductForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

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
        'simkopdes.national_products.live_search_enabled' => true,
        'simkopdes.national_products.live_search_min_chars' => 2,
        'simkopdes.national_products.live_search_max_pages' => 1,
        'simkopdes.national_products.live_search_cache_minutes' => 10,
        'simkopdes.national_products.page_delay_ms' => 0,
    ]);

    Cache::forget(config('simkopdes.auth.token_cache_key'));
});

it('searches national products by name or code', function (): void {
    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-BERAS',
        'name' => 'Beras Premium 5kg',
    ]);

    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-GULA',
        'name' => 'Gula Pasir 1kg',
    ]);

    SimkopdesNationalProduct::query()->updateOrCreate(
        ['product_code' => 'SKU999999999'],
        ['name' => 'BARANG LAINNYA', 'barcode' => null, 'synced_from_simkopdes_at' => now()],
    );

    $options = SimkopdesNationalProductForm::localSearchOptions('beras');

    expect($options)->toHaveKey('SKU-BERAS')
        ->and($options)->not->toHaveKey('SKU-GULA');
});

it('always includes fallback product in search options', function (): void {
    SimkopdesNationalProduct::query()->updateOrCreate(
        ['product_code' => 'SKU999999999'],
        ['name' => 'BARANG LAINNYA', 'barcode' => null, 'synced_from_simkopdes_at' => now()],
    );

    $options = SimkopdesNationalProductForm::localSearchOptions('xyz-tidak-ada');

    expect($options)->toHaveKey('SKU999999999');
});

it('applies national product name and barcode when barcode is empty', function (): void {
    $setValues = [];

    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-MAP',
        'name' => 'Minyak Goreng 1L',
        'barcode' => '8991234567890',
    ]);

    SimkopdesNationalProductForm::applySelection(
        'SKU-MAP',
        function (string $field, mixed $value) use (&$setValues): void {
            $setValues[$field] = $value;
        },
        fn (string $field): mixed => $setValues[$field] ?? null,
    );

    expect($setValues)->toMatchArray([
        'name' => 'Minyak Goreng 1L',
        'barcode' => '8991234567890',
    ]);
});

it('pulls from simkopdes api when admin searches in form select', function (): void {
    $crypto = SimkopdesCrypto::fromConfig();

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'test-token',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/sync-national-product*' => Http::response([
            'message' => 'ok',
            'data' => $crypto->encryptString(json_encode([
                [
                    'kode_produk' => 'SKU-KOPI',
                    'nama_produk' => 'Kopi Bubuk Premium',
                    'barcode_produk' => null,
                ],
            ], JSON_UNESCAPED_UNICODE) ?: '[]'),
            'pagination' => [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 100,
                'total' => 1,
                'has_more' => false,
            ],
        ], 200),
    ]);

    SimkopdesNationalProduct::query()->updateOrCreate(
        ['product_code' => 'SKU999999999'],
        ['name' => 'BARANG LAINNYA', 'barcode' => null, 'synced_from_simkopdes_at' => now()],
    );

    $options = SimkopdesNationalProductForm::searchOptions('kopi');

    expect($options)->toHaveKey('SKU-KOPI')
        ->and(SimkopdesNationalProduct::query()->where('product_code', 'SKU-KOPI')->exists())->toBeTrue();

    Http::assertSentCount(2);
});

it('does not overwrite existing barcode when applying selection', function (): void {
    $setValues = ['barcode' => '1111111111111'];

    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-MAP2',
        'name' => 'Teh Celup',
        'barcode' => '8999999999999',
    ]);

    SimkopdesNationalProductForm::applySelection(
        'SKU-MAP2',
        function (string $field, mixed $value) use (&$setValues): void {
            $setValues[$field] = $value;
        },
        fn (string $field): mixed => $setValues[$field] ?? null,
    );

    expect($setValues['name'])->toBe('Teh Celup')
        ->and($setValues['barcode'])->toBe('1111111111111');
});
