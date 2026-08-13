<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Services\ShuDistributionService;

it('membagikan shu ulang tanpa unique violation setelah distribusi soft-deleted', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-dist-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi SHU Dist',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $period = ShuPeriod::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'shu_amount' => 1_000_000,
        'status' => 'calculated',
    ]);

    $setting = ShuAllocationSetting::create([
        'cooperative_id' => $cooperative->id,
        'is_active' => true,
    ]);

    $jasaModalType = ShuAllocationType::create([
        'cooperative_id' => null,
        'name' => 'Jasa Modal',
        'code' => 'jasa_modal',
        'allocation_type' => 'wajib',
        'order' => 1,
    ]);

    $jasaUsahaType = ShuAllocationType::create([
        'cooperative_id' => null,
        'name' => 'Jasa Usaha',
        'code' => 'jasa_usaha',
        'allocation_type' => 'wajib',
        'order' => 2,
    ]);

    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $setting->id,
        'shu_allocation_type_id' => $jasaModalType->id,
        'is_active' => true,
        'percentage' => 50,
        'order' => 1,
    ]);

    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $setting->id,
        'shu_allocation_type_id' => $jasaUsahaType->id,
        'is_active' => true,
        'percentage' => 50,
        'order' => 2,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201010101010001',
        'full_name' => 'Anggota SHU',
        'gender' => 'male',
        'address' => 'Jl. Tes',
        'phone' => '081234567890',
        'membership_status' => 'active',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'sukarela-'.uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'SA-'.uniqid(),
        'balance' => 100_000,
        'total_deposits' => 100_000,
        'total_withdrawals' => 0,
    ]);

    $leftover = ShuDistribution::create([
        'cooperative_id' => $cooperative->id,
        'shu_period_id' => $period->id,
        'member_id' => $member->id,
        'jasa_modal_amount' => 100,
        'jasa_usaha_amount' => 0,
        'total_amount' => 100,
        'status' => 'pending',
    ]);
    $leftover->delete();

    $service = app(ShuDistributionService::class);

    $first = $service->distributeShu($period->fresh());

    expect($first['jasa_modal_distributions'])->toBe(1)
        ->and(ShuDistribution::query()->where('shu_period_id', $period->id)->count())->toBe(1)
        ->and(ShuDistribution::withTrashed()->where('shu_period_id', $period->id)->count())->toBe(1);

    $second = $service->recalculateDistribution($period->fresh());

    expect($second['jasa_modal_distributions'])->toBe(1)
        ->and($period->fresh()->status)->toBe('distributed')
        ->and(ShuDistribution::query()->where('shu_period_id', $period->id)->count())->toBe(1)
        ->and((float) ShuDistribution::query()->where('shu_period_id', $period->id)->value('jasa_modal_amount'))
        ->toBe(500000.0);
});
