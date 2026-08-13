<?php

use App\Enums\CooperativeType;
use App\Models\Cart;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi API Test',
        'slug' => 'koperasi-api-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko API',
        'slug' => 'toko-api',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    // Buat user + member yang terhubung agar middleware EnsureMemberExists bisa resolve member
    $this->user = User::factory()->create();

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Budi Test',
        'member_number' => 'M-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
        'email' => 'budi@test.com',
    ]);

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Gula 1kg',
        'slug' => 'gula-1kg',
        'sku' => 'GUL1',
        'unit' => 'pcs',
        'purchase_price' => 12000,
        'selling_price' => 15000,
        'stock_quantity' => 100,
        'is_active' => true,
    ]);

    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 100,
        'unit_cost' => 12000,
        'opened_at' => now(),
    ]);

    $this->unitPcs = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Pcs',
        'unit' => 'pcs',
        'conversion_factor' => 1,
        'selling_price' => 15000,
        'is_default' => true,
        'is_active' => true,
        'sort_order' => 0,
    ]);

    $this->unitKarton = ProductUnit::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Karton (12 Pcs)',
        'unit' => 'karton',
        'conversion_factor' => 12,
        'selling_price' => 162000,
        'is_default' => false,
        'is_active' => true,
        'sort_order' => 1,
    ]);
});

it('menambah item ke cart dengan product_unit_id pcs', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/cart', [
            'product_id' => $this->product->id,
            'quantity' => 3,
            'product_unit_id' => $this->unitPcs->id,
        ]);

    $response->assertSuccessful();
    $response->assertJsonPath('data.cart_item.product_unit.id', $this->unitPcs->id);
    $response->assertJsonPath('data.cart_item.quantity', 3);
    $response->assertJsonPath('data.cart_item.unit_price', 15000);

    $this->assertDatabaseHas('carts', [
        'member_id' => $this->member->id,
        'product_id' => $this->product->id,
        'product_unit_id' => $this->unitPcs->id,
        'quantity' => 3,
    ]);
});

it('menambah item ke cart dengan product_unit_id karton', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/cart', [
            'product_id' => $this->product->id,
            'quantity' => 2,
            'product_unit_id' => $this->unitKarton->id,
        ]);

    $response->assertSuccessful();
    $response->assertJsonPath('data.cart_item.product_unit.label', 'Karton (12 Pcs)');
    $response->assertJsonPath('data.cart_item.unit_price', 162000);
});

it('menolak product_unit_id yang tidak aktif', function () {
    $this->unitKarton->update(['is_active' => false]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/cart', [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'product_unit_id' => $this->unitKarton->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'order.invalid_product_unit');
});

it('menolak penambahan cart jika stok base unit tidak cukup', function () {
    // Karton = 12 pcs; stok = 100; 9 karton = 108 pcs > 100
    $response = $this->actingAs($this->user)
        ->postJson('/api/cart', [
            'product_id' => $this->product->id,
            'quantity' => 9,
            'product_unit_id' => $this->unitKarton->id,
        ]);

    $response->assertStatus(422);
    $response->assertJsonPath('message', fn ($v) => str_contains($v, 'stok'));
});

it('mengakumulasi qty jika produk+unit sudah ada di cart', function () {
    Cart::create([
        'member_id' => $this->member->id,
        'product_id' => $this->product->id,
        'product_unit_id' => $this->unitPcs->id,
        'quantity' => 5,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/cart', [
            'product_id' => $this->product->id,
            'quantity' => 3,
            'product_unit_id' => $this->unitPcs->id,
        ]);

    $response->assertSuccessful();
    $this->assertDatabaseHas('carts', [
        'member_id' => $this->member->id,
        'product_unit_id' => $this->unitPcs->id,
        'quantity' => 8,
    ]);
});

it('API produk menyertakan array units dengan tiers', function () {
    ProductUnitTier::create([
        'product_unit_id' => $this->unitPcs->id,
        'min_quantity' => 10,
        'price' => 13000,
        'member_price' => 12500,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/products/'.$this->product->id);

    $response->assertSuccessful();

    $units = $response->json('data.units');
    expect($units)->toBeArray()->not->toBeEmpty();

    $pcsUnit = collect($units)->firstWhere('unit', 'pcs');
    expect($pcsUnit)->not->toBeNull();
    expect($pcsUnit['tiers'])->toHaveCount(1);
    expect($pcsUnit['tiers'][0]['min_quantity'])->toBe(10);
    expect($pcsUnit['tiers'][0]['price'])->toEqual(13000);
});
