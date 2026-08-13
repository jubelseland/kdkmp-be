<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-inventory-'.uniqid(),
        'name' => 'Koperasi Inventory',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Anggota Inventory',
        'member_number' => 'M-INV-001',
        'membership_status' => 'active',
        'phone' => '081234567891',
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Inventory',
        'slug' => 'toko-inventory',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $store->id,
        'name' => 'Gula 1kg',
        'slug' => 'gula-1kg',
        'sku' => 'GL1',
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 12000,
        'selling_price' => 15000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);

    $this->order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $member->id,
        'order_number' => 'ORD-INV-001',
        'subtotal' => 45000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 45000,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'order_date' => '2026-07-20',
    ]);

    OrderDetail::create([
        'order_id' => $this->order->id,
        'product_id' => $this->product->id,
        'store_id' => $store->id,
        'product_name' => $this->product->name,
        'product_sku' => $this->product->sku,
        'unit_label' => 'pcs',
        'conversion_factor' => 1,
        'unit_price' => 15000,
        'quantity' => 3,
        'subtotal' => 45000,
        'cost_price' => 12000,
    ]);
});

it('mengembalikan stok order sekali saja walau restoreForOrder dipanggil dua kali', function () {
    $service = app(OrderInventoryService::class);

    $service->restoreForOrder($this->order);

    expect((int) $this->product->fresh()->stock_quantity)->toBe(13);
    expect($this->order->fresh()->stock_restored_at)->not->toBeNull();

    $service->restoreForOrder($this->order);
    $service->restoreForOrder($this->order->fresh());

    expect((int) $this->product->fresh()->stock_quantity)->toBe(13);
});
