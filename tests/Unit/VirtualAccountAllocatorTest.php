<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Services\PaymentGateway\VirtualAccountAllocator;
use App\Support\MemberNumberGenerator;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
        'nik' => '3201123456789012',
        'full_name' => 'Anggota Allocator',
        'gender' => 'male',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);

    $allocation = app(VirtualAccountAllocator::class)->allocate($member, '6436');

    expect($allocation['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_PRIMARY)
        ->and($allocation['customer_no'])->toBe($member->member_number)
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
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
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
        ->and($allocation['customer_no'])->toMatch('/^8'.now('Asia/Jakarta')->format('ymd').'[1-9]\d{4}$/')
        ->and($allocation['virtual_account_no'])->not->toBe($primary['virtual_account_no'])
        ->and(DB::table('btn_va_number_sequences')->where('customer_no', $allocation['customer_no'])->exists())->toBeTrue();
});

it('mengalokasikan VA dinamis untuk anggota tanpa nomor anggota 12 digit', function (?string $memberNumber): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000789',
        'name' => 'Koperasi Allocator 3',
        'slug' => 'koperasi-allocator-3-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => $memberNumber,
        'nik' => '3201123456789014',
        'full_name' => 'Anggota Tanpa Nomor',
        'gender' => 'male',
        'phone' => '081234567892',
        'membership_status' => 'pending',
    ]));

    $allocation = app(VirtualAccountAllocator::class)->allocate($member, '6436');

    expect($allocation['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_DYNAMIC)
        ->and($allocation['customer_no'])->toMatch('/^8\d{11}$/');
})->with([
    'kosong' => [null],
    'format lama' => ['KMP.27.2003.26.0111'],
]);

it('tidak pernah memberikan nomor VA dinamis yang sama dua kali', function (): void {
    $allocator = app(VirtualAccountAllocator::class);
    $member = new Member;

    $customerNumbers = collect(range(1, 200))->map(fn (): string => $allocator->allocate($member, '6436')['customer_no']);

    expect($customerNumbers->unique())->toHaveCount(200)
        ->and(DB::table('btn_va_number_sequences')->whereIn('customer_no', $customerNumbers)->count())->toBe(200);
});
