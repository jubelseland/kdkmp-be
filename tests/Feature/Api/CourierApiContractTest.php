<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierEducationContent;
use App\Models\CourierWalletTransaction;
use App\Models\CourierWithdrawal;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\FirebaseService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-courier-'.uniqid(),
        'name' => 'Koperasi Courier',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kurir Test',
    ]);

    $this->courier = Courier::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'code' => 'CR-TEST-001',
        'name' => 'Kurir Test',
        'nik' => '3201010101010001',
        'phone' => '081234567890',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B1234XYZ',
        'ktp' => 'couriers/ktp/test.jpg',
        'is_available' => true,
        'is_active' => true,
        'total_deliveries' => 3,
    ]);

    $this->wallet = $this->courier->wallet()->first()
        ?? $this->courier->getOrCreateWallet();
    $this->wallet->update([
        'balance' => 150000,
        'total_earned' => 200000,
        'total_withdrawn' => 50000,
    ]);
    $this->wallet->refresh();

    $this->memberUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->memberUser->id,
        'full_name' => 'Anggota Courier',
        'member_number' => 'M-CR-001',
        'membership_status' => 'active',
        'phone' => '081298765432',
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'COD',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'courier_id' => $this->courier->id,
        'order_number' => 'ORD-CR-001',
        'subtotal' => 50000,
        'discount' => 0,
        'delivery_fee' => 10000,
        'admin_fee' => 0,
        'total_amount' => 60000,
        'delivery_type' => 'pickup',
        'status' => 'on_delivery',
        'payment_method_id' => $this->paymentMethod->id,
        'order_date' => '2026-07-20 10:00:00',
        'tracking_number' => 'TRK-CR-001',
    ]);

    $this->bankAccount = CourierBankAccount::create([
        'courier_id' => $this->courier->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Kurir Test',
        'is_primary' => true,
    ]);
});

it('mengunci kontrak profil kurir dan code not found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/courier/profile')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.code', 'CR-TEST-001')
        ->assertJsonPath('data.is_available', true)
        ->assertJsonPath('data.wallet.balance', 150000)
        ->assertJsonStructure([
            'data' => [
                'id',
                'code',
                'name',
                'phone',
                'vehicle_type',
                'vehicle_number',
                'photo',
                'is_available',
                'total_deliveries',
                'wallet' => ['balance', 'total_earned', 'total_withdrawn'],
            ],
        ]);

    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->actingAs($otherUser)
        ->getJson('/api/courier/profile')
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.not_found');
});

it('mengunci kontrak daftar pesanan dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/courier/orders?per_page=10');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.orders.0.order_number', 'ORD-CR-001')
        ->assertJsonPath('data.orders.0.member.name', 'Anggota Courier')
        ->assertJsonPath('data.orders.0.is_cod', true)
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonStructure([
            'data' => [
                'orders' => [[
                    'id',
                    'order_number',
                    'tracking_number',
                    'status',
                    'delivery_fee',
                    'total_amount',
                    'order_date',
                    'member',
                    'payment_method',
                    'is_cod',
                ]],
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
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.orders.0.order_date'))->toEndWith('Z');
});

it('menolak filter pesanan tidak valid dan mengunci detail', function () {
    $this->actingAs($this->user)
        ->getJson('/api/courier/orders?from_date=2026-07-21&to_date=2026-07-20')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['to_date']]);

    $this->actingAs($this->user)
        ->getJson('/api/courier/orders/'.$this->order->id)
        ->assertSuccessful()
        ->assertJsonPath('data.order_number', 'ORD-CR-001')
        ->assertJsonPath('data.member.phone', '081298765432');

    $this->actingAs($this->user)
        ->getJson('/api/courier/orders/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.order_not_found');
});

it('mengunci kontrak wallet, transaksi, dan penarikan', function () {
    CourierWalletTransaction::create([
        'courier_id' => $this->courier->id,
        'courier_wallet_id' => $this->wallet->id,
        'type' => 'credit',
        'amount' => 10000,
        'balance_before' => 140000,
        'balance_after' => 150000,
        'reference_type' => 'order',
        'reference_id' => $this->order->id,
        'description' => 'Pendapatan ongkir',
    ]);

    CourierWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'courier_id' => $this->courier->id,
        'courier_bank_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => '2026-07-19',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/courier/wallet')
        ->assertSuccessful()
        ->assertJsonPath('data.balance', 150000)
        ->assertJsonStructure([
            'data' => [
                'balance',
                'available_balance',
                'pending_withdrawals',
                'total_earned',
                'total_withdrawn',
            ],
        ]);

    $trx = $this->actingAs($this->user)->getJson('/api/courier/wallet/transactions');
    $trx->assertSuccessful()
        ->assertJsonPath('data.transactions.0.type', 'credit')
        ->assertJsonPath('data.transactions.0.order.order_number', 'ORD-CR-001')
        ->assertJsonPath('meta.pagination.total', 1);
    expect($trx->json('data.transactions.0.created_at'))->toEndWith('Z');

    $wd = $this->actingAs($this->user)->getJson('/api/courier/wallet/withdrawals');
    $wd->assertSuccessful()
        ->assertJsonPath('data.withdrawals.0.amount', 25000)
        ->assertJsonPath('data.withdrawals.0.bank_account.bank_name', 'BRI')
        ->assertJsonPath('data.withdrawals.0.request_date', '2026-07-19')
        ->assertJsonPath('meta.pagination.total', 1);
});

it('mengunci kontrak rekening bank dan penarikan baru', function () {
    $this->actingAs($this->user)
        ->getJson('/api/courier/bank-accounts')
        ->assertSuccessful()
        ->assertJsonPath('data.bank_accounts.0.bank_name', 'BRI')
        ->assertJsonPath('data.bank_accounts.0.is_primary', true);

    $this->actingAs($this->user)
        ->postJson('/api/courier/wallet/withdraw', [
            'amount' => 20000,
            'courier_bank_id' => $this->bankAccount->id,
            'notes' => 'Tarik saldo',
        ])
        ->assertCreated()
        ->assertJsonPath('data.amount', 20000)
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.bank_account.account_number', '1234567890');

    $this->actingAs($this->user)
        ->postJson('/api/courier/wallet/withdraw', [
            'amount' => 999999999,
            'courier_bank_id' => $this->bankAccount->id,
        ])
        ->assertStatus(400)
        ->assertJsonPath('code', 'courier.insufficient_balance');
});

it('mengunci kontrak konten edukasi dan toggle availability', function () {
    $content = CourierEducationContent::create([
        'cooperative_id' => $this->cooperative->id,
        'author_id' => $this->user->id,
        'title' => 'Tips Pengiriman',
        'description' => 'Cara kirim aman',
        'content' => 'Isi konten edukasi',
        'slug' => 'tips-pengiriman',
        'status' => CourierEducationContent::STATUS_PUBLISHED,
        'published_at' => now(),
    ]);

    $list = $this->actingAs($this->user)->getJson('/api/courier/education-contents');
    $list->assertSuccessful()
        ->assertJsonPath('data.education_contents.0.title', 'Tips Pengiriman')
        ->assertJsonPath('meta.pagination.total', 1);
    expect($list->json('data.education_contents.0.published_at'))->toEndWith('Z');

    $this->actingAs($this->user)
        ->getJson('/api/courier/education-contents/'.$content->id)
        ->assertSuccessful()
        ->assertJsonPath('data.slug', 'tips-pengiriman');

    $this->actingAs($this->user)
        ->getJson('/api/courier/education-contents/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.education_not_found');

    $this->actingAs($this->user)
        ->putJson('/api/courier/toggle-availability')
        ->assertSuccessful()
        ->assertJsonPath('data.is_available', false)
        ->assertJsonPath('data.status', 'offline');
});

it('mengunci kontrak statistik, update status, dan fcm token', function () {
    Storage::fake('s3');

    $this->actingAs($this->user)
        ->getJson('/api/courier/statistics')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.total_deliveries', 3)
        ->assertJsonPath('data.total_orders', 1)
        ->assertJsonPath('data.on_delivery_orders', 1)
        ->assertJsonStructure([
            'data' => [
                'total_deliveries',
                'total_orders',
                'completed_orders',
                'delivered_orders',
                'on_delivery_orders',
                'wallet' => [
                    'balance',
                    'available_balance',
                    'pending_withdrawals',
                    'total_earned',
                    'total_withdrawn',
                    'earned_this_month',
                    'earned_this_week',
                ],
                'withdrawals' => ['total', 'pending', 'pending_amount'],
                'recent_activity' => ['deliveries_last_7_days'],
            ],
        ]);

    $this->actingAs($this->user)
        ->post('/api/courier/orders/'.$this->order->id.'/update-status', [
            'status' => 'picked_up',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'notes' => 'Paket diambil',
            'photo' => UploadedFile::fake()->image('pickup.jpg'),
        ], ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'picked_up')
        ->assertJsonPath('data.notes', 'Paket diambil');

    $this->actingAs($this->user)
        ->postJson('/api/courier/update-fcm-token', [
            'fcm_token' => 'test-fcm-token-123',
            'device_type' => 'android',
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    $this->courier->refresh();
    expect($this->courier->fcm_token)->toBe('test-fcm-token-123');
});

it('mengunci kontrak assign courier via POST dan code fcm_token_not_found', function () {
    $this->actingAs($this->user)
        ->postJson('/api/courier/orders/'.$this->order->id.'/assign-courier/'.$this->user->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.fcm_token_not_found');

    $this->actingAs($this->user)
        ->getJson('/api/courier/orders/'.$this->order->id.'/assign-courier/'.$this->user->id)
        ->assertMethodNotAllowed();
});

it('mengirim notifikasi assign courier ketika fcm token tersedia', function () {
    $this->courier->update([
        'fcm_token' => 'courier-fcm-token',
        'device_type' => 'android',
    ]);

    $orderId = (string) $this->order->id;

    $this->mock(FirebaseService::class, function ($mock) use ($orderId) {
        $mock->shouldReceive('sendNotification')
            ->once()
            ->withArgs(function (string $token, string $title, string $body, array $data) use ($orderId): bool {
                return $token === 'courier-fcm-token'
                    && $title === 'Order Baru'
                    && $data['order_id'] === $orderId
                    && $data['type'] === 'NEW_ORDER';
            })
            ->andReturn(['name' => 'projects/test/messages/1']);
    });

    $this->actingAs($this->user)
        ->postJson('/api/courier/orders/'.$this->order->id.'/assign-courier/'.$this->user->id)
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Courier assigned & notification sent');
});
