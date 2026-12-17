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
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;
use App\Services\OrderLifecycleService;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use App\Services\PaymentGateway\PaymentGatewayService;
use App\Support\MemberNumberGenerator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-multi-'.uniqid(),
        'name' => 'Koperasi Multi Toko',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Multi',
        'member_number' => MemberNumberGenerator::generate($this->cooperative->id),
        'nik' => '3201000000000001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    DeliverySetting::updateOrCreate(
        ['cooperative_id' => $this->cooperative->id],
        [
            'price_per_km' => 3000,
            'minimum_distance_km' => 2,
            'minimum_fee' => 10000,
            'weight_threshold_kg' => 8,
            'additional_fee' => 5000,
            'is_active' => true,
        ],
    );

    $makeStore = function (string $name, string $type, int $price, int $weight): array {
        $store = Store::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => $name,
            'slug' => str($name)->slug().'-'.uniqid(),
            'store_type' => $type,
            'is_active' => true,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        $product = Product::create([
            'cooperative_id' => $this->cooperative->id,
            'store_id' => $store->id,
            'name' => 'Produk '.$name,
            'slug' => 'produk-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'type' => $type,
            'weight' => $weight,
            'purchase_price' => 1000,
            'selling_price' => $price,
            'stock_quantity' => 20,
            'is_active' => true,
        ]);

        ProductStockLayer::create([
            'product_id' => $product->id,
            'cooperative_id' => $this->cooperative->id,
            'quantity_remaining' => 20,
            'unit_cost' => 1000,
            'opened_at' => now(),
        ]);

        return [$store, $product];
    };

    [$this->grocery, $this->rice] = $makeStore('Toko Sembako', 'grocery', 65000, 5);
    [$this->general, $this->soap] = $makeStore('Toko Umum', 'general', 10000, 1);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $province = Province::create(['name' => 'Provinsi Uji', 'code' => '92']);
    $regency = Regency::create(['province_id' => $province->id, 'name' => 'Kabupaten Uji', 'code' => '9201']);
    $district = District::create(['regency_id' => $regency->id, 'name' => 'Kecamatan Uji', 'code' => '920101']);
    $village = Village::create(['district_id' => $district->id, 'name' => 'Desa Uji', 'code' => '9201012001']);

    $this->address = MemberAddress::create([
        'member_id' => $this->member->id,
        'label' => 'Rumah',
        'recipient_name' => 'Anggota Multi',
        'recipient_phone' => '081234567890',
        'address' => 'Jl. Uji 1',
        'village_id' => $village->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'is_active' => true,
    ]);

    foreach ([[$this->rice, 2], [$this->soap, 1]] as [$product, $quantity]) {
        $this->actingAs($this->user)
            ->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => $quantity])
            ->assertCreated();
    }

    $this->checkout = fn (array $extra = []) => $this->actingAs($this->user)->postJson('/api/orders/checkout', [
        'delivery_type' => 'delivery',
        'delivery_address_id' => $this->address->id,
        'payment_method_id' => $this->paymentMethod->id,
        ...$extra,
    ]);
});

it('memecah satu checkout menjadi satu pesanan per toko dengan ongkir masing-masing', function () {
    $response = ($this->checkout)()->assertCreated();

    $orders = Order::query()->with('orderDetails')->orderBy('id')->get();

    expect($orders)->toHaveCount(2)
        ->and($orders->pluck('checkout_group')->unique())->toHaveCount(1)
        ->and($orders->first()->checkout_group)->not->toBeNull()
        ->and($orders->pluck('order_number')->unique())->toHaveCount(2)
        ->and($orders->map(fn (Order $order) => $order->orderDetails->pluck('store_id')->unique()->all())->all())
        ->toBe([[$this->grocery->id], [$this->general->id]])
        ->and((float) $orders[0]->delivery_fee)->toBe(15000.0)
        ->and((float) $orders[0]->total_amount)->toBe(145000.0)
        ->and((float) $orders[1]->delivery_fee)->toBe(10000.0)
        ->and((float) $orders[1]->total_amount)->toBe(20000.0)
        ->and(Cart::query()->where('member_id', $this->member->id)->count())->toBe(0);

    $response->assertJsonPath('data.id', $orders[0]->id)
        ->assertJsonPath('data.checkout_group', $orders[0]->checkout_group)
        ->assertJsonPath('data.total_payable', 165000)
        ->assertJsonCount(2, 'data.orders')
        ->assertJsonPath('data.orders.1.id', $orders[1]->id)
        ->assertJsonPath('data.orders.1.total_amount', 20000);
});

it('membatalkan seluruh checkout bila salah satu toko tidak bisa mengantar', function () {
    $this->general->update(['latitude' => null, 'longitude' => null]);

    ($this->checkout)()
        ->assertUnprocessable()
        ->assertJsonPath('code', 'order.delivery_unavailable');

    expect(Order::query()->count())->toBe(0)
        ->and((int) $this->rice->fresh()->stock_quantity)->toBe(20)
        ->and(Cart::query()->where('member_id', $this->member->id)->count())->toBe(2);
});

it('menghitung perkiraan ongkir hanya dari barang toko tersebut', function () {
    $this->actingAs($this->user)
        ->postJson('/api/orders/calculate-shipping', [
            'store_id' => $this->general->id,
            'delivery_address_id' => $this->address->id,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.total_fee', 10000);
});

function useAutomaticPayment(PaymentMethod $paymentMethod): void
{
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

    $paymentMethod->update([
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'settlement_account_number' => '1234567890',
            'settlement_account_holder' => 'Koperasi Multi Toko',
        ],
    ]);
}

describe('pembayaran otomatis satu VA untuk beberapa toko', function () {
    beforeEach(function () {
        useAutomaticPayment($this->paymentMethod);

        $this->response = ($this->checkout)()->assertCreated();
        $this->orders = Order::query()->orderBy('id')->get();
        $this->session = PaymentGatewaySession::query()->sole();
    });

    it('membuat satu VA senilai total semua pesanan', function () {
        expect((float) $this->session->amount)->toBe(165000.0)
            ->and($this->session->payable_id)->toBe($this->orders[0]->id)
            ->and($this->session->request_payload['sibling_payable_ids'])->toBe([$this->orders[1]->id]);

        $this->response->assertJsonPath('data.payment.amount', 165000)
            ->assertJsonPath('data.payment.session_id', $this->session->id);
    });

    it('mengonfirmasi semua pesanan saat VA dibayar', function () {
        $result = app(PaymentGatewayProcessor::class)->processPaidSession($this->session, 165000, []);

        expect($result['success'])->toBeTrue()
            ->and(Order::query()->pluck('status')->all())->toBe(['confirmed', 'confirmed']);
    });

    it('membatalkan semua pesanan dan mengembalikan stok saat VA kedaluwarsa', function () {
        $this->session->update(['expired_at' => now()->subHour()]);

        app(PaymentGatewayService::class)->expireIfPastDue($this->session);

        expect(Order::query()->pluck('status')->all())->toBe(['cancelled', 'cancelled'])
            ->and((int) $this->rice->fresh()->stock_quantity)->toBe(20)
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
    });

    it('tetap membatalkan pesanan lain saat pesanan pertama sudah dibatalkan admin', function () {
        $this->orders[0]->update(['status' => 'cancelled']);
        $this->session->update(['expired_at' => now()->subHour()]);

        app(PaymentGatewayService::class)->expireIfPastDue($this->session);

        expect($this->orders[1]->fresh()->status)->toBe('cancelled')
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
    });

    it('tidak mengonfirmasi sebagian bila salah satu pesanan sudah batal', function () {
        $this->orders[1]->update(['status' => 'cancelled']);

        $result = app(PaymentGatewayProcessor::class)->processPaidSession($this->session, 165000, []);

        expect($result['success'])->toBeFalse()
            ->and($this->orders[0]->fresh()->status)->toBe('pending');
    });

    it('tidak bisa dikonfirmasi admin selama VA belum dibayar', function () {
        expect(fn () => app(OrderLifecycleService::class)->approveByAdmin($this->orders[1], $this->user->id))
            ->toThrow(OrderOperationException::class, 'Virtual Account');

        expect(Order::query()->pluck('status')->all())->toBe(['pending', 'pending'])
            ->and($this->orders[1]->hasLiveVirtualAccount())->toBeTrue();
    });

    it('bisa dikonfirmasi admin setelah VA lunas', function () {
        app(PaymentGatewayProcessor::class)->processPaidSession($this->session, 165000, []);

        app(OrderLifecycleService::class)->approveByAdmin($this->orders[1]->fresh(), $this->user->id);

        expect(Order::query()->orderBy('id')->pluck('status')->all())->toBe(['confirmed', 'processed']);
    });

    it('tidak bisa ditolak admin selama VA masih aktif', function () {
        expect(fn () => app(OrderLifecycleService::class)->rejectByAdmin($this->orders[1], 'Alasan', $this->user->id))
            ->toThrow(OrderOperationException::class, 'Virtual Account');

        expect(Order::query()->pluck('status')->all())->toBe(['pending', 'pending']);
    });

    it('menolak pembatalan oleh anggota selama VA masih aktif', function () {
        $riceStock = (int) $this->rice->fresh()->stock_quantity;
        $soapStock = (int) $this->soap->fresh()->stock_quantity;

        $this->actingAs($this->user)
            ->putJson('/api/orders/'.$this->orders[1]->id.'/cancel')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'order.cannot_cancel');

        expect(Order::query()->pluck('status')->all())->toBe(['pending', 'pending'])
            ->and((int) $this->rice->fresh()->stock_quantity)->toBe($riceStock)
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe($soapStock);
    });
});

describe('transfer manual untuk beberapa toko', function () {
    beforeEach(function () {
        Notification::fake();

        ($this->checkout)()->assertCreated();
        $this->orders = Order::query()->orderBy('id')->get();
        $this->cancel = fn (Order $order) => $this->actingAs($this->user)
            ->putJson('/api/orders/'.$order->id.'/cancel');
    });

    it('membatalkan seluruh checkout selama transfer belum diverifikasi', function () {
        ($this->cancel)($this->orders[1])->assertSuccessful();

        expect(Order::query()->pluck('status')->all())->toBe(['cancelled', 'cancelled'])
            ->and((int) $this->rice->fresh()->stock_quantity)->toBe(20)
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
    });

    it('menolak pembatalan oleh anggota setelah pesanan lunas', function () {
        Order::query()->update(['status' => 'confirmed']);

        ($this->cancel)($this->orders[1])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'order.cannot_cancel');

        expect(Order::query()->pluck('status')->all())->toBe(['confirmed', 'confirmed'])
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(19);
    });

    it('hanya membatalkan pesanan yang dipilih pada pembayaran tunai', function () {
        $this->paymentMethod->update(['type' => 'cash']);

        ($this->cancel)($this->orders[1])->assertSuccessful();

        expect($this->orders[0]->fresh()->status)->toBe('pending');
    });

    it('mengonfirmasi seluruh checkout sekaligus saat admin memverifikasi transfer', function () {
        app(OrderLifecycleService::class)->approveByAdmin($this->orders[1], $this->user->id);

        expect(Order::query()->pluck('status')->all())->toBe(['processed', 'processed'])
            ->and(Order::query()->pluck('processed_by')->all())->toBe([$this->user->id, $this->user->id]);
    });

    it('mengonfirmasi hanya satu pesanan pada pembayaran tunai', function () {
        $this->paymentMethod->update(['type' => 'cash']);

        app(OrderLifecycleService::class)->approveByAdmin($this->orders[1], $this->user->id);

        expect(Order::query()->orderBy('id')->pluck('status')->all())->toBe(['pending', 'processed']);
    });

    it('menolak seluruh checkout yang belum diverifikasi dan mengembalikan stok', function () {
        app(OrderLifecycleService::class)->rejectByAdmin($this->orders[1], 'Bukti transfer tidak valid', $this->user->id);

        expect(Order::query()->pluck('status')->all())->toBe(['cancelled', 'cancelled'])
            ->and(Order::query()->pluck('cancellation_reason')->unique()->all())->toBe(['Bukti transfer tidak valid'])
            ->and(Order::query()->pluck('processed_by')->all())->toBe([$this->user->id, $this->user->id])
            ->and((int) $this->rice->fresh()->stock_quantity)->toBe(20)
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
    });

    it('menolak hanya pesanan yang dipilih pada pembayaran tunai', function () {
        $this->paymentMethod->update(['type' => 'cash']);

        app(OrderLifecycleService::class)->rejectByAdmin($this->orders[1], 'Stok rusak', $this->user->id);

        expect(Order::query()->orderBy('id')->pluck('status')->all())->toBe(['pending', 'cancelled']);
    });

    it('membatalkan hanya satu pesanan lunas lewat admin', function () {
        Order::query()->update(['status' => 'confirmed']);

        app(OrderLifecycleService::class)->rejectByAdmin($this->orders[1], 'Dana dikembalikan', $this->user->id);

        expect(Order::query()->orderBy('id')->pluck('status')->all())->toBe(['confirmed', 'cancelled'])
            ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
    });

    it('tidak menolak pesanan yang sudah diproses', function () {
        Order::query()->update(['status' => 'processed']);

        expect(fn () => app(OrderLifecycleService::class)->rejectByAdmin($this->orders[0], 'Alasan', $this->user->id))
            ->toThrow(OrderOperationException::class);

        expect($this->orders[0]->fresh()->status)->toBe('processed');
    });

    it('menampilkan total transfer gabungan kepada admin', function () {
        expect($this->orders[0]->checkoutSummary())->toBe([
            'order_numbers' => $this->orders->pluck('order_number')->all(),
            'total_amount' => 165000.0,
        ]);
    });
});

it('membatalkan semua pesanan saat VA gagal disiapkan', function () {
    $this->paymentMethod->update([
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => ['provider' => 'tidak-dikenal', 'channel' => 'virtual_account'],
    ]);

    ($this->checkout)()->assertUnprocessable();

    expect(Order::query()->pluck('status')->all())->toBe(['cancelled', 'cancelled'])
        ->and((int) $this->soap->fresh()->stock_quantity)->toBe(20);
});
