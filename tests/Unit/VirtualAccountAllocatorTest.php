<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Services\PaymentGateway\VirtualAccountAllocator;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('mengalokasikan VA primary jika belum ada pending primary', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000123',
        'name' => 'Koperasi Allocator',
        'slug' => 'koperasi-allocator-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201123456789012',
        'full_name' => 'Anggota Allocator',
        'gender' => 'male',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);

    $allocation = app(VirtualAccountAllocator::class)->allocate($member, '6436');

    expect($allocation['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_PRIMARY)
        ->and($allocation['customer_no'])->toBe(str_pad((string) $member->id, 12, '0', STR_PAD_LEFT))
        ->and(strlen($allocation['virtual_account_no']))->toBe(17);
});

it('mengalokasikan VA dinamis jika primary masih pending', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000456',
        'name' => 'Koperasi Allocator 2',
        'slug' => 'koperasi-allocator-2-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201123456789013',
        'full_name' => 'Anggota Allocator 2',
        'gender' => 'male',
        'phone' => '081234567891',
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'settlement_account_number' => '1234567890',
        ],
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $primary = VirtualAccountNumberGenerator::primaryForMember($member, '6436');

    PaymentGatewaySession::create([
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => $paymentMethod->id,
        'member_id' => $member->id,
        'provider' => 'btn',
        'channel' => 'virtual_account',
        'va_strategy' => VirtualAccountNumberGenerator::STRATEGY_PRIMARY,
        'customer_no' => $primary['customer_no'],
        'partner_service_id' => $primary['partner_service_id'],
        'payable_type' => 'saving_transaction',
        'payable_id' => 1,
        'external_order_id' => $primary['virtual_account_no'],
        'external_trx_id' => 'TRX-PRIMARY',
        'amount' => 10000,
        'currency' => 'IDR',
        'status' => PaymentGatewaySession::STATUS_PENDING,
    ]);

    $allocation = app(VirtualAccountAllocator::class)->allocate($member, '6436');

    expect($allocation['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_DYNAMIC)
        ->and($allocation['customer_no'])->toStartWith('8')
        ->and($allocation['virtual_account_no'])->not->toBe($primary['virtual_account_no']);
});
