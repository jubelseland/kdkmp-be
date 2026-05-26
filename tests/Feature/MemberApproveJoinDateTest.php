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

function createCooperativeForMemberApprove(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000777',
        'name' => 'Koperasi Approve Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

function seedRequiredSavingTypes(Cooperative $cooperative): void
{
    foreach ([
        ['name' => 'Simpanan Pokok', 'code' => 'POKOK-'.$cooperative->id],
        ['name' => 'Simpanan Wajib', 'code' => 'WAJIB-'.$cooperative->id],
        ['name' => 'Simpanan Sukarela', 'code' => 'SUKARELA-'.$cooperative->id],
    ] as $type) {
        SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => $type['name'],
            'code' => $type['code'],
            'minimum_amount' => 100000,
            'is_active' => true,
        ]);
    }
}

it('mempertahankan tanggal bergabung dari form atau import saat disetujui', function (): void {
    $cooperative = createCooperativeForMemberApprove();
    seedRequiredSavingTypes($cooperative);

    $joinDate = Carbon::parse('2026-01-01');

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890111',
        'full_name' => 'Budi Januari',
        'gender' => 'male',
        'phone' => '081234567811',
        'membership_status' => 'pending',
        'join_date' => $joinDate,
    ]);

    $member->approve();

    expect($member->fresh()->join_date?->format('Y-m-d'))->toBe('2026-01-01')
        ->and($member->fresh()->membership_status)->toBe('active');
});

it('membuat periode tagihan simpanan pokok sesuai tanggal bergabung', function (): void {
    $cooperative = createCooperativeForMemberApprove();
    seedRequiredSavingTypes($cooperative);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890112',
        'full_name' => 'Siti Januari',
        'gender' => 'female',
        'phone' => '081234567812',
        'membership_status' => 'pending',
        'join_date' => '2026-01-01',
    ]);

    $member->approve();

    $obligation = SavingObligation::query()
        ->where('member_id', $member->id)
        ->whereHas('savingType', fn ($q) => $q->where('name', 'like', '%pokok%'))
        ->first();

    expect($obligation)->not->toBeNull()
        ->and($obligation->period_year)->toBe(2026)
        ->and($obligation->period_month)->toBe(1);
});

it('mengisi tanggal bergabung hari ini jika belum diisi saat disetujui', function (): void {
    $cooperative = createCooperativeForMemberApprove();
    seedRequiredSavingTypes($cooperative);

    Carbon::setTestNow('2026-03-15 10:00:00');

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890113',
        'full_name' => 'Tanpa Tanggal Bergabung',
        'gender' => 'male',
        'phone' => '081234567813',
        'membership_status' => 'pending',
        'join_date' => null,
    ]);

    $member->approve();

    expect($member->fresh()->join_date?->format('Y-m-d'))->toBe('2026-03-15');

    $obligation = SavingObligation::query()->where('member_id', $member->id)->first();

    expect($obligation?->period_year)->toBe(2026)
        ->and($obligation?->period_month)->toBe(3);

    Carbon::setTestNow();
});
