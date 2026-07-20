<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-marketplace-'.uniqid(),
        'name' => 'Koperasi Marketplace',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Marketplace',
        'member_number' => 'M-MKT-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Marketplace',
        'slug' => 'toko-marketplace',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
        'display_order' => 1,
    ]);

    $this->category = ProductCategory::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Sembako',
        'description' => 'Kategori sembako',
        'type' => 'grocery',
        'is_active' => true,
        'display_order' => 1,
    ]);

    $this->childCategory = ProductCategory::create([
        'cooperative_id' => $this->cooperative->id,
        'parent_id' => $this->category->id,
        'name' => 'Beras',
        'description' => 'Sub kategori beras',
        'type' => 'grocery',
        'is_active' => true,
        'display_order' => 1,
    ]);

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras Premium 5kg',
        'slug' => 'beras-premium-5kg',
        'sku' => 'BRP5',
        'unit' => 'pcs',
        'type' => 'grocery',
        'description' => 'Beras premium kemasan 5kg',
        'purchase_price' => 50000,
        'selling_price' => 65000,
        'stock_quantity' => 20,
        'is_featured' => true,
        'is_active' => true,
    ]);

    $this->product->categories()->attach($this->category->id);

    $this->productUnit = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Pcs',
        'unit' => 'pcs',
        'conversion_factor' => 1,
        'selling_price' => 65000,
        'is_default' => true,
        'is_active' => true,
        'sort_order' => 0,
    ]);
});

it('mengunci kontrak daftar toko dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/stores');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'stores' => [
                    [
                        'id',
                        'name',
                        'slug',
                        'store_type',
                        'is_active',
                        'display_order',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.stores.0.created_at'))->toEndWith('Z');
});

it('mengunci kontrak daftar produk dengan meta.pagination tanpa purchase_price', function () {
    $response = $this->actingAs($this->user)->getJson('/api/products');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'products' => [
                    [
                        'id',
                        'sku',
                        'name',
                        'slug',
                        'selling_price',
                        'store',
                        'categories',
                        'units',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ],
            'meta' => [
                'pagination',
            ],
            'links',
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.products.0.purchase_price');

    expect($response->json('data.products.0.created_at'))->toEndWith('Z');
    expect($response->json('data.products.0.units.0.id'))->toBe($this->productUnit->id);
});

it('mengunci kontrak produk per toko dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/stores/'.$this->store->id.'/products');

    $response->assertSuccessful()
        ->assertJsonPath('data.store.id', $this->store->id)
        ->assertJsonPath('data.products.0.id', $this->product->id)
        ->assertJsonStructure([
            'meta' => ['pagination'],
            'links',
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.products.0.purchase_price');
});

it('mengunci kontrak detail produk dengan purchase_price dan ISO timestamp', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/products/'.$this->product->slug);

    $response->assertSuccessful()
        ->assertJsonPath('data.id', $this->product->id)
        ->assertJsonPath('data.purchase_price', 50000)
        ->assertJsonPath('data.units.0.id', $this->productUnit->id);

    expect($response->json('data.created_at'))->toEndWith('Z');
});

it('mengunci kontrak daftar kategori dengan children_count tanpa N+1', function () {
    DB::enableQueryLog();

    $response = $this->actingAs($this->user)->getJson('/api/categories?parent_id=');

    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $query) => str_contains(strtolower($query), 'product_categories'))
        ->count();

    $response->assertSuccessful();

    $categories = collect($response->json('data.categories'));
    $parent = $categories->firstWhere('id', $this->category->id);

    expect($parent)->not->toBeNull()
        ->and($parent['children_count'])->toBe(1)
        ->and($queries)->toBeLessThanOrEqual(3);
});

it('mengunci code error marketplace tidak ditemukan', function () {
    $this->actingAs($this->user)
        ->getJson('/api/stores/999999')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'store.not_found')
        ->assertJsonMissingPath('errors');

    $this->actingAs($this->user)
        ->getJson('/api/products/tidak-ada-slug')
        ->assertNotFound()
        ->assertJsonPath('code', 'product.not_found');

    $this->actingAs($this->user)
        ->getJson('/api/categories/tidak-ada-slug')
        ->assertNotFound()
        ->assertJsonPath('code', 'category.not_found');
});

it('mengembalikan store.not_found saat toko tidak ada pada endpoint produk toko', function () {
    $this->actingAs($this->user)
        ->getJson('/api/stores/999999/products')
        ->assertNotFound()
        ->assertJsonPath('code', 'store.not_found');
});

it('menolak filter marketplace yang tidak valid dengan code validation_failed', function () {
    $this->actingAs($this->user)
        ->getJson('/api/products?sort_by=invalid&per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['sort_by', 'per_page']);

    $this->actingAs($this->user)
        ->getJson('/api/stores?type=invalid-type')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['type.0']);
});

it('memfilter produk berdasarkan store_id melalui repository', function () {
    $otherStore = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Lain',
        'slug' => 'toko-lain',
        'store_type' => 'general',
        'is_official' => false,
        'is_active' => true,
    ]);

    Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $otherStore->id,
        'name' => 'Produk Toko Lain',
        'slug' => 'produk-toko-lain',
        'sku' => 'PTL1',
        'unit' => 'pcs',
        'type' => 'general',
        'purchase_price' => 10000,
        'selling_price' => 12000,
        'stock_quantity' => 5,
        'is_active' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/products?store_id='.$this->store->id);

    $response->assertSuccessful()
        ->assertJsonPath('data.products.0.id', $this->product->id)
        ->assertJsonPath('meta.pagination.total', 1);
});
