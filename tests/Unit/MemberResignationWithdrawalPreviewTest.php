<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Services\MemberResignationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('mengembalikan preview saldo pokok dan wajib untuk approve pengunduran diri', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-resign-preview-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Resign Preview',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $wajib = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'simpanan-wajib',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $sukarela = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890999',
        'full_name' => 'Anggota Preview',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => 'ACC-POKOK-'.$suffix,
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $wajib->id,
        'account_number' => 'ACC-WAJIB-'.$suffix,
        'balance' => 50000,
        'total_deposits' => 50000,
        'total_withdrawals' => 0,
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $sukarela->id,
        'account_number' => 'ACC-SUKARELA-'.$suffix,
        'balance' => 999999,
        'total_deposits' => 999999,
        'total_withdrawals' => 0,
    ]);

    $resignation = MemberResignation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'resignation_number' => 'RES-PREVIEW-'.$suffix,
        'reason' => 'Alasan pengunduran diri untuk preview saldo',
        'status' => 'pending',
        'request_date' => now()->toDateString(),
    ]);

    $preview = app(MemberResignationService::class)->getWithdrawalPreview($resignation);

    expect($preview['items'])->toHaveCount(2)
        ->and($preview['total'])->toBe(150000.0)
        ->and(collect($preview['items'])->pluck('name')->all())->toContain('Simpanan Pokok', 'Simpanan Wajib')
        ->and(collect($preview['items'])->pluck('name')->all())->not->toContain('Simpanan Sukarela');
});
