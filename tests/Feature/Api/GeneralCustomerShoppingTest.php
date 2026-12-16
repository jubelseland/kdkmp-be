<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\DeliverySetting;
use App\Models\District;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $province = Province::create(['name' => 'Provinsi Uji', 'code' => '93']);
    $regency = Regency::create(['province_id' => $province->id, 'name' => 'Kabupaten Uji', 'code' => '9301']);
    $district = District::create(['regency_id' => $regency->id, 'name' => 'Kecamatan Uji', 'code' => '930101']);
    $this->village = Village::create(['district_id' => $district->id, 'name' => 'Desa Uji', 'code' => '9301012001']);

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-umum-'.uniqid(),
        'name' => 'Koperasi Umum',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->buyer = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Pembeli Umum',
        'phone' => '6281200000009',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko',
        'slug' => 'toko-umum-'.uniqid(),
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
        'latitude' => -6.2,
        'longitude' => 106.8,
    ]);
    DeliverySetting::updateOrCreate(['cooperative_id' => $this->cooperative->id], [
        'price_per_km' => 3000, 'minimum_distance_km' => 2, 'minimum_fee' => 10000,
        'weight_threshold_kg' => 100, 'additional_fee' => 0, 'is_active' => true,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Gula',
        'slug' => 'gula-'.uniqid(),
        'sku' => 'GL-'.uniqid(),
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'member_selling_price' => 12000,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 20,
        'unit_cost' => 10000,
        'opened_at' => now(),
    ]);
    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->makeAddress = fn () => $this->actingAs($this->buyer)->postJson('/api/member-addresses', [
        'label' => 'Rumah',
        'recipient_name' => 'Pembeli Umum',
        'recipient_phone' => '081200000009',
        'address' => 'Jl. Uji 1',
        'village_id' => $this->village->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
    ])->assertCreated()->json('data.id');

    $this->buy = function (): Order {
        $addressId = ($this->makeAddress)();
        $this->actingAs($this->buyer)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 2])->assertCreated();
        $this->actingAs($this->buyer)->postJson('/api/orders/checkout', [
            'delivery_type' => 'delivery',
            'delivery_address_id' => $addressId,
            'payment_method_id' => $this->paymentMethod->id,
        ])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };

    $this->joinAs = function (string $status): Member {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'user_id' => $this->buyer->id,
            'full_name' => 'Pembeli Jadi Anggota',
            'member_number' => 'AG-'.uniqid(),
            'membership_status' => $status,
        ]);
        $this->buyer->unsetRelation('member');

        return $member;
    };
});

it('membiarkan yang belum menjadi anggota belanja dengan harga umum', function (): void {
    $this->actingAs($this->buyer)->getJson('/api/products')->assertSuccessful()
        ->assertJsonPath('data.products.0.selling_price', 15000);
    $this->actingAs($this->buyer)->getJson('/api/stores')->assertSuccessful();

    $order = ($this->buy)();

    expect($order->member_id)->toBeNull()
        ->and($order->user_id)->toBe($this->buyer->id)
        ->and((float) $order->subtotal)->toBe(30000.0)
        ->and($order->customer_name)->toBe('Pembeli Umum');

    $this->actingAs($this->buyer)->getJson('/api/orders')->assertSuccessful()
        ->assertJsonPath('data.orders.0.id', $order->id);
    $this->actingAs($this->buyer)->getJson("/api/orders/{$order->id}")->assertSuccessful();
    $this->actingAs($this->buyer)
        ->putJson("/api/orders/{$order->id}/cancel", ['cancellation_reason' => 'Salah pesan barang'])
        ->assertSuccessful();
});

it('mencatat calon atau anggota tidak aktif sebagai pelanggan umum', function (string $status): void {
    ($this->joinAs)($status);

    $order = ($this->buy)();

    expect($order->member_id)->toBeNull()->and((float) $order->subtotal)->toBe(30000.0);
})->with(['pending', 'inactive', 'suspended', 'resigned']);

it('memberi anggota aktif harga anggota dan mencatat pesanan atas namanya', function (): void {
    $member = ($this->joinAs)('active');

    $order = ($this->buy)();

    expect($order->member_id)->toBe($member->id)
        ->and($order->user_id)->toBe($this->buyer->id)
        ->and((float) $order->subtotal)->toBe(24000.0);
});

it('tetap menampilkan pesanan lama setelah pembeli menjadi anggota', function (): void {
    $order = ($this->buy)();
    ($this->joinAs)('active');

    $this->actingAs($this->buyer)->getJson('/api/orders')->assertSuccessful()
        ->assertJsonPath('data.orders.0.id', $order->id);
});

it('tidak memperlihatkan data belanja milik pembeli lain', function (): void {
    $order = ($this->buy)();
    $addressId = $order->delivery_address_id;
    $other = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->actingAs($other)->getJson("/api/orders/{$order->id}")->assertNotFound();
    $this->actingAs($other)->getJson("/api/member-addresses/{$addressId}")->assertNotFound();
    $this->actingAs($other)->getJson('/api/cart')->assertSuccessful()->assertJsonPath('data.summary.total_items', 0);
});

it('tetap menutup layanan anggota bagi pelanggan umum', function (): void {
    $this->actingAs($this->buyer)->getJson('/api/loans')->assertNotFound()->assertJsonPath('code', 'member_not_found');
});

it('menolak belanja dari akun tanpa koperasi', function (): void {
    $this->actingAs(User::factory()->create(['cooperative_id' => null]))
        ->getJson('/api/cart')
        ->assertForbidden()
        ->assertJsonPath('code', 'shopper.no_cooperative');
});

it('membuat Virtual Account sekali pakai atas nama pelanggan umum', function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    config([
        'services.btn.institution_code' => '6436',
        'services.btn.api_key' => 'test-api-key',
        'services.btn.api_secret' => 'test-api-secret',
        'services.btn.oauth_id' => 'test-oauth-id',
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
        'services.btn.private_key_path' => storage_path('keys/btn_private_key.pem'),
        'services.btn.va_expiry_minutes' => 30,
    ]);
    if (! file_exists(storage_path('keys/btn_private_key.pem'))) {
        @mkdir(storage_path('keys'), 0777, true);
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $privateKey);
        file_put_contents(storage_path('keys/btn_private_key.pem'), $privateKey);
    }
    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'fake-token', 'expiresIn' => 900]),
        '*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043012', 'responseMessage' => 'Bill not found']),
        '*/transfer-va/create-va' => fn ($request) => Http::response([
            'responseCode' => '2002700',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => $request['virtualAccountNo'],
                'trxId' => $request['trxId'],
                'expiredDate' => now()->addMinutes(30)->toIso8601String(),
            ],
        ]),
    ]);
    $this->paymentMethod->update([
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => ['provider' => 'btn', 'channel' => 'virtual_account', 'settlement_account_number' => '00012345678'],
    ]);

    $order = ($this->buy)();
    $session = PaymentGatewaySession::query()->latest('id')->firstOrFail();

    expect($session->member_id)->toBeNull()
        ->and($session->user_id)->toBe($this->buyer->id);
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/transfer-va/create-va')
        && str_contains(strtoupper($request['virtualAccountName']), 'PEMBELI UMUM'));

    $this->actingAs($this->buyer)->getJson("/api/payments/gateway/sessions/{$session->id}")->assertSuccessful();
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]))
        ->getJson("/api/payments/gateway/sessions/{$session->id}")
        ->assertNotFound();
});
