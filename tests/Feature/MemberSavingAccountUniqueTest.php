<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cooperativeForSavingAccountUnique(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000666',
        'name' => 'Koperasi Unik Rekening',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

function pokokSavingTypeFor(Cooperative $cooperative): SavingType
{
    return SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-UNIQUE-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);
}

it('tidak membuat rekening ganda saat createSavingAccount dipanggil dua kali', function (): void {
    $cooperative = cooperativeForSavingAccountUnique();
    $pokok = pokokSavingTypeFor($cooperative);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890201',
        'full_name' => 'Anggota Unik',
        'gender' => 'male',
        'phone' => '081234567820',
        'membership_status' => 'active',
    ]);

    $first = $member->createSavingAccount($pokok);
    $second = $member->createSavingAccount($pokok);

    expect($second->id)->toBe($first->id)
        ->and(SavingAccount::query()->where('member_id', $member->id)->where('saving_type_id', $pokok->id)->count())->toBe(1);
});

it('memulihkan rekening yang pernah di-soft-delete alih-alih membuat baru', function (): void {
    $cooperative = cooperativeForSavingAccountUnique();
    $pokok = pokokSavingTypeFor($cooperative);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890202',
        'full_name' => 'Anggota Restore',
        'gender' => 'female',
        'phone' => '081234567821',
        'membership_status' => 'active',
    ]);

    $account = $member->createSavingAccount($pokok);
    $accountNumber = $account->account_number;
    $account->delete();

    $restored = $member->createSavingAccount($pokok);

    expect($restored->id)->toBe($account->id)
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->account_number)->toBe($accountNumber)
        ->and(SavingAccount::query()->where('member_id', $member->id)->where('saving_type_id', $pokok->id)->count())->toBe(1);
});

it('database menolak insert rekening duplikat untuk member dan jenis yang sama', function (): void {
    $cooperative = cooperativeForSavingAccountUnique();
    $pokok = pokokSavingTypeFor($cooperative);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890203',
        'full_name' => 'Anggota DB Unique',
        'gender' => 'male',
        'phone' => '081234567822',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => '2025001999',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    expect(fn () => SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => '2025001998',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]))->toThrow(QueryException::class);
});
