<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Product;
use App\Models\Province;
use App\Models\Regency;
use App\Models\SimkopdesNationalProduct;
use App\Models\Store;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('persists simkopdes product code on product', function (): void {
    $province = Province::create(['code' => '36', 'name' => 'Banten']);
    $regency = Regency::create(['code' => '3601', 'name' => 'Tangerang', 'province_id' => $province->id]);
    $district = District::create(['code' => '360101', 'name' => 'Kecamatan', 'regency_id' => $regency->id]);
    $village = Village::create(['code' => '36010101', 'name' => 'Desa', 'district_id' => $district->id]);

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test',
        'slug' => 'koperasi-test',
        'village_id' => $village->id,
        'status' => 'active',
        'type' => CooperativeType::Umum->value,
    ]);

    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko',
        'slug' => 'toko',
        'store_type' => 'grocery',
        'is_active' => true,
    ]);

    SimkopdesNationalProduct::factory()->create([
        'product_code' => 'SKU-TEST',
        'name' => 'Produk Nasional Test',
    ]);

    $product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'name' => 'Nama Display Toko',
        'slug' => 'nama-display-toko',
        'sku' => 'SKU-LOKAL-1',
        'unit' => 'pcs',
        'selling_price' => 10000,
        'stock_quantity' => 5,
        'simkopdes_product_code' => 'SKU-TEST',
        'is_active' => true,
    ]);

    expect($product->simkopdesNationalProduct?->name)->toBe('Produk Nasional Test')
        ->and($product->name)->toBe('Nama Display Toko');
});
