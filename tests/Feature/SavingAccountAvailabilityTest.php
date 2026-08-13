<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\SavingAccountAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hanya menawarkan jenis simpanan aktif yang belum dimiliki anggota', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000555',
        'name' => 'Koperasi Availability',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-AV-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $wajib = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-AV-'.$cooperative->id,
        'minimum_amount' => 50000,
        'is_active' => true,
    ]);

    SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Nonaktif',
        'code' => 'OFF-AV-'.$cooperative->id,
        'minimum_amount' => 10000,
        'is_active' => false,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890301',
        'full_name' => 'Anggota Filter',
        'gender' => 'male',
        'phone' => '081234567830',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => '2025001301',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $options = SavingAccountAvailability::savingTypeOptionsForMember($member->id);

    expect($options)->toHaveKey($wajib->id)
        ->and($options)->not->toHaveKey($pokok->id)
        ->and(collect($options)->keys())->not->toContain(
            SavingType::query()->where('code', 'OFF-AV-'.$cooperative->id)->value('id'),
        );
});

it('mendeteksi rekening duplikat untuk pasangan anggota dan jenis simpanan', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000556',
        'name' => 'Koperasi Duplikat',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-DUP-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890302',
        'full_name' => 'Anggota Duplikat',
        'gender' => 'female',
        'phone' => '081234567831',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => '2025001302',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    expect(SavingAccountAvailability::memberHasAccount($member->id, $pokok->id))->toBeTrue();
});

it('createSavingAccount via anggota tetap idempotent setelah validasi form', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000557',
        'name' => 'Koperasi Create Path',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-CP-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890303',
        'full_name' => 'Anggota Create Path',
        'gender' => 'male',
        'phone' => '081234567832',
        'membership_status' => 'active',
    ]);

    $first = $member->createSavingAccount($pokok);
    $second = $member->createSavingAccount($pokok);

    expect($second->id)->toBe($first->id)
        ->and(SavingAccountAvailability::memberHasAccount($member->id, $pokok->id))->toBeTrue();
});
