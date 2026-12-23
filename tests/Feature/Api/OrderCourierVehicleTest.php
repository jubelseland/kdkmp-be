<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\MediaUrl;
use Laravel\Sanctum\Sanctum;

it('menyertakan foto dan kendaraan kurir di detail pesanan tanpa data pribadi', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-kendaraan',
        'name' => 'Koperasi Kendaraan',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $buyer = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $buyer->id,
        'full_name' => 'Pembeli',
        'member_number' => 'M-KD-001',
        'membership_status' => 'active',
        'phone' => '081298765432',
    ]);
    $courier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'code' => 'KR-KD',
        'name' => 'Ajis',
        'nik' => '3200000000000001',
        'phone' => '085864806651',
        'vehicle_type' => 'motorcycle',
        'vehicle_brand' => 'Honda Beat',
        'vehicle_number' => 'B 1234 CD',
        'photo' => 'couriers/photos/ajis.jpg',
        'ktp' => 'couriers/ktp/ajis.jpg',
    ]);
    $order = Order::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'courier_id' => $courier->id,
        'order_number' => 'ORD-KD-001',
        'subtotal' => 50000,
        'discount' => 0,
        'delivery_fee' => 10000,
        'admin_fee' => 0,
        'total_amount' => 60000,
        'delivery_type' => 'delivery',
        'status' => 'on_delivery',
        'payment_method_id' => PaymentMethod::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'COD',
            'type' => 'cash',
            'is_active' => true,
            'requires_proof' => false,
        ])->id,
        'order_date' => '2026-07-20 10:00:00',
    ]);

    Sanctum::actingAs($buyer);

    $this->getJson("/api/v1/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.courier.vehicle_type', 'motorcycle')
        ->assertJsonPath('data.courier.vehicle_type_label', 'Motor')
        ->assertJsonPath('data.courier.vehicle_brand', 'Honda Beat')
        ->assertJsonPath('data.courier.vehicle_number', 'B 1234 CD')
        ->assertJsonPath('data.courier.photo_url', MediaUrl::fromKey('couriers/photos/ajis.jpg'))
        ->assertJsonMissingPath('data.courier.nik')
        ->assertJsonMissingPath('data.courier.ktp');
});
