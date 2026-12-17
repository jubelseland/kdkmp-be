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
use App\Services\SavingTypeService;
use App\Services\ShuDistributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-modal-'.uniqid(),
        'name' => 'Koperasi SHU Modal',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'shu_amount' => 1_000_000,
        'status' => 'calculated',
    ]);

    $setting = ShuAllocationSetting::create([
        'cooperative_id' => $this->cooperative->id,
        'is_active' => true,
    ]);

    foreach (['jasa_modal', 'jasa_usaha'] as $order => $code) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $setting->id,
            'shu_allocation_type_id' => ShuAllocationType::create([
                'cooperative_id' => null,
                'name' => $code,
                'code' => $code,
                'allocation_type' => 'wajib',
                'order' => $order + 1,
            ])->id,
            'is_active' => true,
            'percentage' => 50,
            'order' => $order + 1,
        ]);
    }

    $type = fn (string $name, array $overrides = []): SavingType => SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => $name,
        'code' => strtoupper($name).uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
        ...$overrides,
    ]);
    $this->wajib = $type('wajib');
    $this->sukarela = $type('sukarela');

    $this->saver = function (array $balances): Member {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => 'Penyimpan '.uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        foreach ($balances as [$savingType, $balance]) {
            SavingAccount::updateOrCreate(
                ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
                [
                    'cooperative_id' => $this->cooperative->id,
                    'account_number' => 'SA-'.uniqid(),
                    'balance' => $balance,
                    'total_deposits' => $balance,
                    'total_withdrawals' => 0,
                ],
            );
        }

        return $member;
    };

    $this->jasaModal = fn (Member $member): float => (float) ShuDistribution::query()
        ->where('member_id', $member->id)
        ->value('jasa_modal_amount');
});

it('menghitung semua jenis simpanan bila koperasi tidak mengubah pengaturan', function (): void {
    $first = ($this->saver)([[$this->wajib, 100000], [$this->sukarela, 300000]]);
    $second = ($this->saver)([[$this->wajib, 100000]]);

    app(ShuDistributionService::class)->distributeShu($this->period);

    expect(($this->jasaModal)($first))->toBe(400000.0)
        ->and(($this->jasaModal)($second))->toBe(100000.0);
});

it('tidak menghitung jenis simpanan yang dikeluarkan dari jasa modal', function (): void {
    $this->sukarela->update(['counts_for_shu_capital' => false]);
    $first = ($this->saver)([[$this->wajib, 100000], [$this->sukarela, 300000]]);
    $second = ($this->saver)([[$this->wajib, 100000]]);
    $voluntaryOnly = ($this->saver)([[$this->sukarela, 500000]]);

    app(ShuDistributionService::class)->distributeShu($this->period);

    expect(($this->jasaModal)($first))->toBe(250000.0)
        ->and(($this->jasaModal)($second))->toBe(250000.0)
        ->and(ShuDistribution::where('member_id', $voluntaryOnly->id)->exists())->toBeFalse();
});

it('menyimpan pengaturan jasa modal saat jenis simpanan dipulihkan dari arsip', function (): void {
    $this->sukarela->delete();

    $result = app(SavingTypeService::class)->createOrRestore([
        'code' => $this->sukarela->code,
        'name' => 'Sukarela Baru',
        'minimum_amount' => 0,
        'counts_for_shu_capital' => false,
    ], $this->cooperative->id);

    expect($result->savingType->counts_for_shu_capital)->toBeFalse();
});
