<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\OrderLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('mengonfirmasi pesanan admin dari pending menjadi processed', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ord-adm-'.$suffix,
        'name' => 'Koperasi Order Admin',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Order',
        'member_number' => 'M-OA-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $order = Order::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'payment_method_id' => $paymentMethod->id,
        'order_number' => 'ORD-'.$suffix,
        'order_date' => now()->toDateString(),
        'status' => 'pending',
        'delivery_type' => 'pickup',
        'subtotal' => 10000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 10000,
    ]);

    $updated = app(OrderLifecycleService::class)->approveByAdmin($order, $admin->id);

    expect($updated->status)->toBe('processed')
        ->and($updated->processed_by)->toBe($admin->id)
        ->and($updated->confirmation_date)->not->toBeNull();
});

it('menyelesaikan pesanan pickup yang sudah diproses', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ord-pick-'.$suffix,
        'name' => 'Koperasi Order Pickup',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Pickup',
        'member_number' => 'M-OP-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $order = Order::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'payment_method_id' => $paymentMethod->id,
        'order_number' => 'ORDP-'.$suffix,
        'order_date' => now()->toDateString(),
        'status' => 'processed',
        'delivery_type' => 'pickup',
        'subtotal' => 10000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 10000,
        'confirmation_date' => now()->toDateString(),
        'processed_by' => $admin->id,
    ]);

    $updated = app(OrderLifecycleService::class)->updatePickupStatus(
        $order,
        ['status' => 'completed'],
        $admin->id,
    );

    expect($updated->status)->toBe('completed')
        ->and($updated->completed_date)->not->toBeNull();
});
