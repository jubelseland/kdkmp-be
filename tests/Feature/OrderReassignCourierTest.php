<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Exceptions\OrderOperationException;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\DeliveryTracking;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\CourierAutoAssignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();
});

function reassignSetup(): array
{
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-reassign-'.uniqid(),
        'name' => 'Koperasi Reassign',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Reassign',
        'member_number' => 'M-RE-'.uniqid(),
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Cash',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $oldCourier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'code' => 'CR-OLD-'.uniqid(),
        'name' => 'Kurir Lama',
        'nik' => '3201'.str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
        'phone' => '0812'.random_int(10000000, 99999999),
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B1111AAA',
        'ktp' => 'couriers/ktp/old.jpg',
        'is_available' => true,
        'is_active' => true,
    ]);

    $newCourier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'code' => 'CR-NEW-'.uniqid(),
        'name' => 'Kurir Baru',
        'nik' => '3201'.str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
        'phone' => '0813'.random_int(10000000, 99999999),
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B2222BBB',
        'ktp' => 'couriers/ktp/new.jpg',
        'is_available' => true,
        'is_active' => true,
    ]);

    $order = Order::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'order_number' => 'ORD-RE-'.uniqid(),
        'subtotal' => 50000,
        'discount' => 0,
        'delivery_fee' => 5000,
        'admin_fee' => 0,
        'total_amount' => 55000,
        'delivery_type' => 'delivery',
        'status' => 'on_delivery',
        'payment_method_id' => $paymentMethod->id,
        'courier_id' => $oldCourier->id,
        'courier_assigned_at' => now()->subHour(),
        'order_date' => now()->toDateString(),
    ]);

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $oldCourier->id,
        'status' => DeliveryTracking::STATUS_ASSIGNED,
        'notes' => 'Assign awal',
    ]);

    return compact('cooperative', 'order', 'oldCourier', 'newCourier');
}

it('mengganti driver dan menambah tracking assigned', function (): void {
    ['order' => $order, 'oldCourier' => $oldCourier, 'newCourier' => $newCourier] = reassignSetup();

    $result = app(CourierAutoAssignService::class)->reassignOrderToCourier(
        $order,
        (int) $newCourier->id,
        'Driver tidak bisa lanjut',
    );

    expect($result['order']->courier_id)->toBe($newCourier->id)
        ->and($result['old_courier']->id)->toBe($oldCourier->id)
        ->and($result['new_courier']->id)->toBe($newCourier->id)
        ->and($order->fresh()->courier_notes)->toBe('Driver tidak bisa lanjut')
        ->and(
            DeliveryTracking::query()
                ->where('order_id', $order->id)
                ->where('courier_id', $newCourier->id)
                ->where('status', DeliveryTracking::STATUS_ASSIGNED)
                ->exists()
        )->toBeTrue();
});

it('menolak reassign ke driver yang sama jika status terakhir bukan on_hold', function (): void {
    ['order' => $order, 'oldCourier' => $oldCourier] = reassignSetup();

    app(CourierAutoAssignService::class)->reassignOrderToCourier(
        $order,
        (int) $oldCourier->id,
        'Sama',
    );
})->throws(OrderOperationException::class, 'Driver baru tidak boleh sama dengan driver saat ini.');

it('mengizinkan reassign ke driver yang sama saat status terakhir on_hold', function (): void {
    ['order' => $order, 'oldCourier' => $oldCourier] = reassignSetup();

    $this->travel(1)->seconds();

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $oldCourier->id,
        'status' => DeliveryTracking::STATUS_ON_HOLD,
        'notes' => 'Ditunda',
    ]);

    $result = app(CourierAutoAssignService::class)->reassignOrderToCourier(
        $order,
        (int) $oldCourier->id,
        'Resume pengiriman',
    );

    expect($result['order']->courier_id)->toBe($oldCourier->id)
        ->and($result['message'])->toContain('Resume pengiriman');
});

it('mengecualikan driver on_hold dari opsi eligible', function (): void {
    ['order' => $order, 'oldCourier' => $oldCourier, 'newCourier' => $newCourier] = reassignSetup();

    $this->travel(1)->seconds();

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $newCourier->id,
        'status' => DeliveryTracking::STATUS_ON_HOLD,
        'notes' => 'Pernah on hold',
    ]);

    // Setelah on_hold dari newCourier, latest status = on_hold → keduanya eligible (resume mode)
    // Buat tracking assigned lagi agar latest bukan on_hold, lalu pastikan newCourier tersaring.
    $this->travel(1)->seconds();

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $oldCourier->id,
        'status' => DeliveryTracking::STATUS_ASSIGNED,
        'notes' => 'Assign ulang ke old',
    ]);

    $options = app(CourierAutoAssignService::class)->eligibleCouriersForReassign($order->fresh());

    expect($options)->not->toHaveKey($oldCourier->id)
        ->and($options)->not->toHaveKey($newCourier->id);
});

it('menolak driver yang pernah on_hold bila latest status bukan on_hold', function (): void {
    ['order' => $order, 'oldCourier' => $oldCourier, 'newCourier' => $newCourier] = reassignSetup();

    $this->travel(1)->seconds();

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $newCourier->id,
        'status' => DeliveryTracking::STATUS_ON_HOLD,
        'notes' => 'Pernah on hold',
    ]);

    $this->travel(1)->seconds();

    DeliveryTracking::create([
        'order_id' => $order->id,
        'courier_id' => $oldCourier->id,
        'status' => DeliveryTracking::STATUS_ASSIGNED,
        'notes' => 'Kembali ke old',
    ]);

    app(CourierAutoAssignService::class)->reassignOrderToCourier(
        $order,
        (int) $newCourier->id,
        'Coba lagi',
    );
})->throws(
    OrderOperationException::class,
    'Driver ini tidak dapat di-assign kembali karena sebelumnya telah membuat status on_hold untuk pesanan ini.',
);
