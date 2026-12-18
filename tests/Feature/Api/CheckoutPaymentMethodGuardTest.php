<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\DeliverySetting;
use App\Models\District;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-guard-'.uniqid(),
        'name' => 'Koperasi Guard',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Checkout',
        'member_number' => 'M-GUARD-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Checkout',
        'slug' => 'toko-guard-'.uniqid(),
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
        'latitude' => -6.2,
        'longitude' => 106.8,
    ]);

    DeliverySetting::updateOrCreate(
        ['cooperative_id' => $this->cooperative->id],
        [
            'price_per_km' => 3000,
            'minimum_distance_km' => 2,
            'minimum_fee' => 10000,
            'weight_threshold_kg' => 100,
            'additional_fee' => 0,
            'is_active' => true,
        ],
    );

    $product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras 5kg',
        'slug' => 'beras-guard-'.uniqid(),
        'sku' => 'BRG5',
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 50000,
        'selling_price' => 65000,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);

    ProductStockLayer::create([
        'product_id' => $product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 20,
        'unit_cost' => 50000,
        'opened_at' => now(),
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $province = Province::create(['name' => 'Provinsi Uji', 'code' => '91']);
    $regency = Regency::create(['province_id' => $province->id, 'name' => 'Kabupaten Uji', 'code' => '9101']);
    $district = District::create(['regency_id' => $regency->id, 'name' => 'Kecamatan Uji', 'code' => '910101']);
    $village = Village::create(['district_id' => $district->id, 'name' => 'Desa Uji', 'code' => '9101012001']);

    $this->address = MemberAddress::create([
        'member_id' => $this->member->id,
        'label' => 'Rumah',
        'recipient_name' => 'Anggota Checkout',
        'recipient_phone' => '081234567890',
        'address' => 'Jl. Uji 1',
        'village_id' => $village->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'is_active' => true,
    ]);

    $this->actingAs($this->user)
        ->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => 2])
        ->assertCreated();
});

function checkoutWith(int $paymentMethodId)
{
    return test()->actingAs(test()->user)->postJson('/api/orders/checkout', [
        'delivery_type' => 'delivery',
        'delivery_address_id' => test()->address->id,
        'payment_method_id' => $paymentMethodId,
    ]);
}

it('menolak checkout marketplace dengan metode kredit anggota, tanpa mengirim barang atau memotong stok', function () {
    $credit = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kredit anggota',
        'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
        'is_active' => true,
    ]);

    checkoutWith($credit->id)->assertStatus(404)->assertJsonPath('code', 'order.payment_method_not_found');

    expect(Order::count())->toBe(0)
        ->and((int) Product::first()->stock_quantity)->toBe(20);
});

it('menolak checkout marketplace dengan metode yang dibatasi ke jenis transaksi lain', function () {
    $posOnly = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Khusus Kasir',
        'type' => 'bank_transfer',
        'is_active' => true,
        'allowed_transaction_types' => ['pos'],
    ]);

    checkoutWith($posOnly->id)->assertStatus(404)->assertJsonPath('code', 'order.payment_method_not_found');

    expect(Order::count())->toBe(0);
});

it('tetap menerima metode untuk semua jenis dan metode yang mengizinkan marketplace', function () {
    $marketplace = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Marketplace',
        'type' => 'bank_transfer',
        'is_active' => true,
        'allowed_transaction_types' => ['marketplace', 'pos'],
    ]);

    checkoutWith($this->paymentMethod->id)->assertSuccessful();
    $this->actingAs($this->user)->postJson('/api/cart', ['product_id' => Product::first()->id, 'quantity' => 1])->assertCreated();
    checkoutWith($marketplace->id)->assertSuccessful();
});

it('menolak metode kredit anggota untuk setoran simpanan lewat API', function () {
    $credit = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kredit anggota',
        'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
        'is_active' => true,
    ]);

    expect(fn () => App\Support\PaymentGatewayApiHelper::resolvePaymentMethod($credit->id, $this->cooperative->id))
        ->toThrow(RuntimeException::class);
    expect(fn () => App\Support\PaymentGatewayApiHelper::resolvePaymentMethod($this->paymentMethod->id, $this->cooperative->id))
        ->not->toThrow(RuntimeException::class);
});
