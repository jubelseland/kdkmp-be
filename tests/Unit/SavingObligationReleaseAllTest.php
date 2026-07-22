<?php

use App\Enums\CooperativeType;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingObligation;
use App\Models\SavingType;
use App\Services\SavingObligationBulkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('merilis semua kewajiban belum release pada periode tertentu', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-rel-'.$suffix,
        'name' => 'Koperasi Release',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-R-'.$suffix,
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Release',
        'member_number' => 'M-REL-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $obligation = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => 3,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => false,
    ]);

    $result = app(SavingObligationBulkService::class)->releaseAll(
        (int) $cooperative->id,
        2026,
        3,
    );

    expect($result->released)->toBe(1)
        ->and($obligation->refresh()->is_release)->toBeTrue();
});

it('menolak release jika tidak ada kewajiban yang bisa dirilis', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-rel-empty-'.$suffix,
        'name' => 'Koperasi Release Empty',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    expect(fn () => app(SavingObligationBulkService::class)->releaseAll(
        (int) $cooperative->id,
        2026,
        4,
    ))->toThrow(SavingOperationException::class);
});
