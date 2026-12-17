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
        'slug' => 'koperasi-checkout-'.uniqid(),
        'name' => 'Koperasi Checkout',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Checkout',
        'member_number' => 'M-CHECKOUT-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Checkout',
        'slug' => 'toko-checkout-'.uniqid(),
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
        'slug' => 'beras-checkout-'.uniqid(),
        'sku' => 'BRC5',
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

it('mengabaikan diskon, biaya admin, dan ongkir kiriman client saat diantar', function () {
    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'delivery',
            'delivery_address_id' => $this->address->id,
            'payment_method_id' => $this->paymentMethod->id,
            'delivery_fee' => 1,
            'admin_fee' => 99999,
            'discount' => 130000,
        ])
        ->assertCreated();

    $order = Order::query()->sole();

    expect((float) $order->delivery_fee)->toBe(10000.0)
        ->and((float) $order->admin_fee)->toBe(0.0)
        ->and((float) $order->discount)->toBe(0.0)
        ->and((float) $order->total_amount)->toBe(140000.0);
});

it('tidak mengenakan ongkir untuk ambil di toko walau client mengirimnya', function () {
    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'pickup',
            'payment_method_id' => $this->paymentMethod->id,
            'delivery_fee' => 5000,
            'discount' => 130000,
        ])
        ->assertCreated();

    $order = Order::query()->sole();

    expect((float) $order->delivery_fee)->toBe(0.0)
        ->and((float) $order->total_amount)->toBe(130000.0);
});

it('menolak diantar ke alamat tanpa koordinat', function () {
    $this->address->update(['latitude' => null, 'longitude' => null]);

    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'delivery',
            'delivery_address_id' => $this->address->id,
            'payment_method_id' => $this->paymentMethod->id,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'order.address_coordinates_missing');

    expect(Order::query()->count())->toBe(0);
});

it('tidak mengirim harga beli pada detail produk', function () {
    $product = Product::query()->sole();

    $this->actingAs($this->user)
        ->getJson('/api/products/'.$product->slug)
        ->assertSuccessful()
        ->assertJsonMissingPath('data.purchase_price');
});

it('tidak menyimpan alamat anggota lain pada pesanan ambil di toko', function () {
    $otherUser = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-CHECKOUT-002',
        'membership_status' => 'active',
        'phone' => '081200000000',
    ]);
    $otherAddress = $this->address->replicate()->fill(['member_id' => $otherMember->id]);
    $otherAddress->save();

    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'pickup',
            'delivery_address_id' => $otherAddress->id,
            'payment_method_id' => $this->paymentMethod->id,
        ])
        ->assertCreated();

    expect(Order::query()->sole()->delivery_address_id)->toBeNull();
});

dataset('pengiriman belum siap', [
    'toko tanpa koordinat' => [fn () => $this->store->update(['latitude' => null, 'longitude' => null])],
    'koperasi tanpa pengaturan ongkir' => [fn () => DeliverySetting::query()->update(['is_active' => false])],
]);

it('menolak checkout diantar saat ongkir tidak bisa dihitung', function (Closure $breakDelivery) {
    $breakDelivery->call($this);

    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'delivery',
            'delivery_address_id' => $this->address->id,
            'payment_method_id' => $this->paymentMethod->id,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'order.delivery_unavailable');

    expect(Order::query()->count())->toBe(0);
})->with('pengiriman belum siap');

it('menolak perkiraan ongkir saat ongkir tidak bisa dihitung', function (Closure $breakDelivery) {
    $breakDelivery->call($this);

    $this->actingAs($this->user)
        ->postJson('/api/orders/calculate-shipping', [
            'store_id' => $this->store->id,
            'delivery_address_id' => $this->address->id,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'order.delivery_unavailable');
})->with('pengiriman belum siap');

it('tetap mengizinkan gratis ongkir yang memang diatur koperasi', function () {
    DeliverySetting::query()->update(['price_per_km' => 0, 'minimum_fee' => 0]);

    $this->actingAs($this->user)
        ->postJson('/api/orders/checkout', [
            'delivery_type' => 'delivery',
            'delivery_address_id' => $this->address->id,
            'payment_method_id' => $this->paymentMethod->id,
        ])
        ->assertCreated();

    expect((float) Order::query()->sole()->delivery_fee)->toBe(0.0);
});
