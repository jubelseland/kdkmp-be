<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\DeliveryTracking;
use App\Models\Member;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-auto-selesai',
        'name' => 'Koperasi Auto Selesai',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Auto Selesai',
        'member_number' => 'M-AS-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $courier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'code' => 'CR-AS-1',
        'name' => 'Kurir Auto Selesai',
        'nik' => '3201000000000009',
        'phone' => '081200000009',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B9999ZZZ',
        'ktp' => 'couriers/ktp/auto.jpg',
        'is_available' => true,
        'is_active' => true,
    ]);

    $this->deliveredAt = function (string $time) use ($cooperative, $member, $courier): Order {
        $this->travelTo($time);

        $order = Order::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'subtotal' => 50000,
            'total_amount' => 50000,
            'delivery_type' => 'delivery',
            'status' => 'on_delivery',
            'courier_id' => $courier->id,
            'order_date' => now(),
        ]);

        DeliveryTracking::create([
            'order_id' => $order->id,
            'courier_id' => $courier->id,
            'status' => DeliveryTracking::STATUS_DELIVERED,
        ]);

        return $order;
    };
});

it('menyelesaikan pesanan yang sudah sampai lebih dari 24 jam', function (): void {
    $old = ($this->deliveredAt)('2026-03-08 14:00:00');
    $recent = ($this->deliveredAt)('2026-03-09 23:00:00');

    expect($old->fresh()->status)->toBe('delivered');

    $this->travelTo('2026-03-10 01:00:00');
    $this->artisan('order:auto-complete-delivered')->assertSuccessful();

    expect($old->fresh()->status)->toBe('completed')
        ->and($old->fresh()->completed_date->toDateString())->toBe('2026-03-10')
        ->and($recent->fresh()->status)->toBe('delivered');
});

it('tidak mengubah apa pun pada dry run', function (): void {
    $order = ($this->deliveredAt)('2026-03-08 14:00:00');

    $this->travelTo('2026-03-10 01:00:00');
    $this->artisan('order:auto-complete-delivered', ['--dry-run' => true])
        ->expectsOutputToContain($order->order_number)
        ->assertSuccessful();

    expect($order->fresh()->status)->toBe('delivered');
});
