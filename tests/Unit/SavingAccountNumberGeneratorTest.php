<?php

use App\Enums\CooperativeType;
use App\Helpers\NumberGenerator;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('menghasilkan nomor rekening pokok dengan format tahun jenis urut', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000333',
        'name' => 'Koperasi Nomor Rekening',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-NUM-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $number = NumberGenerator::generateSavingAccountNumber($pokok);

    expect($number)->toMatch('/^\d{4}001\d{3}$/')
        ->and(substr($number, 0, 4))->toBe(date('Y'))
        ->and(substr($number, 4, 3))->toBe('001');
});

it('menaikkan urutan berdasarkan rekening terakhir dengan kode jenis yang sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000334',
        'name' => 'Koperasi Urutan',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $wajib = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-NUM-'.$cooperative->id,
        'minimum_amount' => 50000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890501',
        'full_name' => 'Anggota Urut',
        'gender' => 'male',
        'phone' => '081234567850',
        'membership_status' => 'active',
    ]);

    $year = date('Y');

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $wajib->id,
        'account_number' => $year.'002005',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $next = NumberGenerator::generateSavingAccountNumber($wajib);

    expect($next)->toBe($year.'002006');
});

it('approve dan form preview memakai generator yang sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000335',
        'name' => 'Koperasi Satu Generator',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $sukarela = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKARELA-NUM-'.$cooperative->id,
        'minimum_amount' => 25000,
        'is_active' => true,
    ]);

    $fromHelper = NumberGenerator::generateSavingAccountNumber($sukarela);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890502',
        'full_name' => 'Anggota Generator',
        'gender' => 'female',
        'phone' => '081234567851',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $sukarela->id,
        'account_number' => $fromHelper,
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $fromMember = $member->createSavingAccount($sukarela);

    expect($fromMember->account_number)->toBe($fromHelper);
});
