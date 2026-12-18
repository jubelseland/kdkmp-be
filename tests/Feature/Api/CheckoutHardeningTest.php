<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\Cooperative;
use App\Models\DeliverySetting;
use App\Models\District;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;
use App\Observers\OrderObserver;
use App\Policies\OrderPolicy;
use App\Services\OrderLifecycleService;
use App\Services\Settlement\OrderPaymentSettlementService;
use Illuminate\Support\Facades\Http;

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

function hardeningCheckout(int $paymentMethodId)
{
    return test()->actingAs(test()->user)->postJson('/api/orders/checkout', [
        'delivery_type' => 'delivery',
        'delivery_address_id' => test()->address->id,
        'payment_method_id' => $paymentMethodId,
    ]);
}

function hardeningMakeOrder(array $attributes): Order
{
    return Order::create($attributes + [
        'subtotal' => 50000,
        'total_amount' => 50000,
        'delivery_type' => 'delivery',
        'order_date' => now(),
    ]);
}

function hardeningVaMethod(): PaymentMethod
{
    config([
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
        'services.btn.private_key_path' => storage_path('keys/btn_private_key.pem'),
    ]);

    if (! file_exists(storage_path('keys/btn_private_key.pem'))) {
        @mkdir(storage_path('keys'), 0777, true);
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $privateKey);
        file_put_contents(storage_path('keys/btn_private_key.pem'), $privateKey);
    }

    return PaymentMethod::create([
        'cooperative_id' => test()->cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'is_active' => true,
        'account_details' => ['provider' => 'btn', 'channel' => 'virtual_account', 'settlement_account_number' => '123', 'settlement_account_holder' => 'Koperasi'],
    ]);
}

it('#3 menolak checkout tanpa bukti transfer bila metode mewajibkan bukti', function () {
    $this->paymentMethod->update(['requires_proof' => true]);

    hardeningCheckout($this->paymentMethod->id)->assertStatus(422)->assertJsonPath('code', 'order.transfer_proof_required');

    expect(Order::count())->toBe(0)
        ->and((int) Product::first()->stock_quantity)->toBe(20);
});

it('#3 admin tidak bisa menyetujui pesanan transfer yang tidak punya bukti', function () {
    $this->paymentMethod->update(['requires_proof' => false]);
    hardeningCheckout($this->paymentMethod->id)->assertSuccessful();

    $order = Order::sole();
    $order->paymentMethod->update(['requires_proof' => true]);
    $order->update(['transfer_proof' => null]);

    expect(fn () => app(OrderLifecycleService::class)->approveByAdmin($order->fresh(), $this->user->id))
        ->toThrow(OrderOperationException::class);

    expect($order->fresh()->status)->toBe('pending');
});

it('#4a VA gagal dibuat: checkout ditolak, stok dan keranjang kembali', function () {
    $va = hardeningVaMethod();
    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'fake-token', 'expiresIn' => 900]),
        '*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043012', 'responseMessage' => 'Bill not found']),
        '*/transfer-va/create-va' => Http::response(['responseCode' => '5002700', 'responseMessage' => 'Gagal'], 500),
    ]);

    hardeningCheckout($va->id)->assertStatus(422);

    expect(Order::query()->where('status', '!=', 'cancelled')->count())->toBe(0)
        ->and((int) Product::first()->stock_quantity)->toBe(20)
        ->and(Cart::count())->toBe(1);
});

it('#4b pesanan pending dengan metode otomatis tidak bisa disetujui admin', function () {
    $this->paymentMethod->update(['type' => 'virtual_account', 'payment_mode' => PaymentMode::Automatic]);
    hardeningCheckout($this->paymentMethod->id); // VA tidak tersedia di test ini; pesanan mungkin gagal, buat manual
    Order::query()->delete();

    $order = hardeningMakeOrder([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'user_id' => $this->user->id,
        'payment_method_id' => $this->paymentMethod->id,
        'status' => 'pending',
    ]);

    expect(fn () => app(OrderLifecycleService::class)->approveByAdmin($order, $this->user->id))
        ->toThrow(OrderOperationException::class);
});

it('#4c konfirmasi pembayaran terlambat tidak memundurkan pesanan yang sedang dikirim', function () {
    $order = hardeningMakeOrder([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'user_id' => $this->user->id,
        'status' => 'on_delivery',
    ]);

    app(OrderPaymentSettlementService::class)->confirmPayment($order);

    expect($order->fresh()->status)->toBe('on_delivery');
});

it('#4d pesanan dengan VA aktif tidak bisa dihapus lewat observer maupun policy', function () {
    $order = hardeningMakeOrder([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'user_id' => $this->user->id,
        'status' => 'pending',
    ]);

    $live = Mockery::mock($order)->makePartial();
    $live->shouldReceive('hasLiveVirtualAccount')->andReturn(true);

    expect(app(OrderPolicy::class)->delete($this->user, $live))->toBeFalse()
        ->and(fn () => (new OrderObserver)->deleting($live))->toThrow(OrderOperationException::class);
});

it('#6 keranjang boleh berisi produk sama dengan satuan berbeda, stok dihitung dari total', function () {
    $product = Product::first();
    $karton = ProductUnit::create([
        'product_id' => $product->id,
        'cooperative_id' => $this->cooperative->id,
        'label' => 'Karton',
        'unit' => 'karton',
        'conversion_factor' => 10,
        'selling_price' => 600000,
        'is_active' => true,
        'is_default' => false,
    ]);
    Cart::query()->forceDelete();

    $this->actingAs($this->user)->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
    $this->actingAs($this->user)->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => 1, 'product_unit_id' => $karton->id])->assertCreated();

    expect(Cart::count())->toBe(2);

    // 1 pcs + 1 karton (10) = 11; menambah 1 karton lagi menjadi 21 > stok 20.
    $this->actingAs($this->user)->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => 1, 'product_unit_id' => $karton->id])
        ->assertStatus(422);

    hardeningCheckout($this->paymentMethod->id)->assertSuccessful();
    expect((int) $product->fresh()->stock_quantity)->toBe(9);
});
