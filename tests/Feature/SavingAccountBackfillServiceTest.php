<?php

use App\Data\SavingAccountBackfillResult;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Services\SavingAccountBackfillService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cooperativeForBackfill(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000666',
        'name' => 'Koperasi Backfill',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

function activeMemberForBackfill(Cooperative $cooperative, string $suffix): Member
{
    return Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890'.$suffix,
        'full_name' => 'Anggota Backfill '.$suffix,
        'gender' => 'male',
        'phone' => '0812345678'.$suffix,
        'membership_status' => 'active',
        'join_date' => '2026-01-15',
    ]);
}

it('membuat rekening untuk anggota aktif yang belum punya jenis simpanan', function (): void {
    $cooperative = cooperativeForBackfill();
    $service = app(SavingAccountBackfillService::class);

    $newType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Khusus',
        'code' => 'KHUSUS-'.$cooperative->id,
        'minimum_amount' => 25000,
        'is_active' => true,
    ]);

    $memberA = activeMemberForBackfill($cooperative, '01');
    $memberB = activeMemberForBackfill($cooperative, '02');

    Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '320123456789099',
        'full_name' => 'Anggota Pending',
        'gender' => 'female',
        'phone' => '081234567899',
        'membership_status' => 'pending',
    ]);

    $result = $service->backfill($newType);

    expect($result)->toBeInstanceOf(SavingAccountBackfillResult::class)
        ->and($result->created)->toBe(2)
        ->and($result->skipped)->toBe(0)
        ->and($result->failed)->toBe(0);

    expect(SavingAccount::query()
        ->where('saving_type_id', $newType->id)
        ->whereIn('member_id', [$memberA->id, $memberB->id])
        ->count())->toBe(2);
});

it('melewati anggota yang sudah punya rekening jenis tersebut', function (): void {
    $cooperative = cooperativeForBackfill();
    $service = app(SavingAccountBackfillService::class);

    $type = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-BF-'.$cooperative->id,
        'minimum_amount' => 50000,
        'is_active' => true,
    ]);

    $withAccount = activeMemberForBackfill($cooperative, '11');
    $withoutAccount = activeMemberForBackfill($cooperative, '12');

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $withAccount->id,
        'saving_type_id' => $type->id,
        'account_number' => '2025001999',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $result = $service->backfill($type);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($result->failed)->toBe(0);
});

it('idempotent saat backfill dijalankan dua kali', function (): void {
    $cooperative = cooperativeForBackfill();
    $service = app(SavingAccountBackfillService::class);

    $type = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUK-BF-'.$cooperative->id,
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    activeMemberForBackfill($cooperative, '21');

    $first = $service->backfill($type);
    $second = $service->backfill($type);

    expect($first->created)->toBe(1)
        ->and($second->created)->toBe(0)
        ->and($second->skipped)->toBe(1);

    expect(SavingAccount::query()->where('saving_type_id', $type->id)->count())->toBe(1);
});

it('melempar pengecualian jika jenis simpanan tidak aktif', function (): void {
    $cooperative = cooperativeForBackfill();

    $inactive = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Nonaktif',
        'code' => 'OFF-BF-'.$cooperative->id,
        'minimum_amount' => 10000,
        'is_active' => false,
    ]);

    app(SavingAccountBackfillService::class)->backfill($inactive);
})->throws(InvalidArgumentException::class);

it('menghitung anggota yang masih perlu rekening', function (): void {
    $cooperative = cooperativeForBackfill();
    $service = app(SavingAccountBackfillService::class);

    $type = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-CNT-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $withAccount = activeMemberForBackfill($cooperative, '31');
    activeMemberForBackfill($cooperative, '32');

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $withAccount->id,
        'saving_type_id' => $type->id,
        'account_number' => '2025001888',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    expect($service->countActiveMembers($cooperative->id))->toBe(2)
        ->and($service->countMembersNeedingAccount($type))->toBe(1);
});
