<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    NotificationFacade::fake();
});

function cooperativeForPokokObligation(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000444',
        'name' => 'Koperasi Pokok Obligation',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

it('membuat kewajiban pokok saat rekening pokok ditambahkan manual', function (): void {
    $cooperative = cooperativeForPokokObligation();

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-OBL-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-OBL-'.$cooperative->id,
        'minimum_amount' => 50000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890401',
        'full_name' => 'Anggota Pokok Manual',
        'gender' => 'male',
        'phone' => '081234567840',
        'membership_status' => 'active',
        'join_date' => '2026-01-01',
    ]);

    $member->createSavingAccount($pokok);

    $obligation = SavingObligation::query()
        ->where('member_id', $member->id)
        ->where('saving_type_id', $pokok->id)
        ->first();

    expect($obligation)->not->toBeNull()
        ->and($obligation->period_year)->toBe(2026)
        ->and($obligation->period_month)->toBe(1)
        ->and($obligation->status)->toBe('pending')
        ->and($obligation->is_release)->toBeTrue();
});

it('tidak membuat kewajiban saat rekening non-pokok ditambahkan manual', function (): void {
    $cooperative = cooperativeForPokokObligation();

    $wajib = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-ONLY-'.$cooperative->id,
        'minimum_amount' => 50000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890402',
        'full_name' => 'Anggota Wajib Saja',
        'gender' => 'female',
        'phone' => '081234567841',
        'membership_status' => 'active',
        'join_date' => '2026-02-15',
    ]);

    $member->createSavingAccount($wajib);

    expect(SavingObligation::query()->where('member_id', $member->id)->count())->toBe(0);
});

it('tidak menduplikasi kewajiban pokok jika sudah ada', function (): void {
    $cooperative = cooperativeForPokokObligation();

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-DUP-OBL-'.$cooperative->id,
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890403',
        'full_name' => 'Anggota Obligation Dup',
        'gender' => 'male',
        'phone' => '081234567842',
        'membership_status' => 'active',
        'join_date' => Carbon::parse('2025-06-10'),
    ]);

    $member->ensureSimpananPokokObligation($pokok);
    $member->createSavingAccount($pokok);

    expect(SavingObligation::query()
        ->where('member_id', $member->id)
        ->where('saving_type_id', $pokok->id)
        ->count())->toBe(1);
});
