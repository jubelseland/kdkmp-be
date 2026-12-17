<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\CourierBankAccount;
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
        'slug' => 'koperasi-guard-'.uniqid(),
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
        'code' => 'CR-GD-001',
        'name' => 'Kurir Test',
        'nik' => '3201010101010009',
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
        'order_number' => 'ORD-GD-001',
        'subtotal' => 50000,
        'discount' => 0,
        'delivery_fee' => 10000,
        'admin_fee' => 0,
        'total_amount' => 60000,
        'delivery_type' => 'pickup',
        'status' => 'on_delivery',
        'payment_method_id' => $this->paymentMethod->id,
        'order_date' => '2026-07-20 10:00:00',
        'tracking_number' => 'TRK-GD-001',
    ]);

    $this->bankAccount = CourierBankAccount::create([
        'courier_id' => $this->courier->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Kurir Test',
        'is_primary' => true,
    ]);
});

it('menolak kurir mengubah status pesanan yang belum diproses atau sudah dibatalkan', function (string $status): void {
    Storage::fake('s3');
    $this->order->update(['status' => $status]);

    $this->actingAs($this->user)
        ->post('/api/courier/orders/'.$this->order->id.'/update-status', [
            'status' => 'picked_up',
            'photo' => UploadedFile::fake()->image('pickup.jpg'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'courier.order_not_deliverable');

    expect($this->order->fresh()->status)->toBe($status)
        ->and($this->order->deliveryTrackings()->count())->toBe(0);
})->with(['pending', 'confirmed', 'cancelled', 'completed']);

it('menolak notifikasi pesanan baru dari akun yang tidak berhak', function (): void {
    $this->courier->update(['fcm_token' => 'token-kurir', 'device_type' => 'android']);
    $this->mock(FirebaseService::class, fn ($mock) => $mock->shouldNotReceive('sendNotification'));

    $this->actingAs($this->memberUser)
        ->postJson('/api/courier/orders/'.$this->order->id.'/assign-courier/'.$this->user->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.order_not_found');
});

it('menolak notifikasi untuk pesanan yang tidak ditugaskan ke kurir itu', function (): void {
    $this->courier->update(['fcm_token' => 'token-kurir', 'device_type' => 'android']);
    $this->order->update(['courier_id' => null]);
    $this->mock(FirebaseService::class, fn ($mock) => $mock->shouldNotReceive('sendNotification'));

    $this->actingAs($this->user)
        ->postJson('/api/courier/orders/'.$this->order->id.'/assign-courier/'.$this->user->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'courier.order_not_found');
});
