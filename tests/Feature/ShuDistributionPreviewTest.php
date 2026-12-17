<?php

use App\Enums\CooperativeType;
use App\Enums\ShuCapitalBalanceMethod;
use App\Filament\Resources\ShuPeriods\Pages\ListShuPeriods;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\ShuDistributionService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-pratinjau-'.uniqid(),
        'name' => 'Koperasi SHU Pratinjau',
        'type' => CooperativeType::KDKMP,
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

    $this->setting = ShuAllocationSetting::create([
        'cooperative_id' => $this->cooperative->id,
        'is_active' => true,
        'description' => 'Alokasi 2025',
    ]);

    foreach (['jasa_modal' => 60, 'jasa_usaha' => 40] as $code => $percentage) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $this->setting->id,
            'shu_allocation_type_id' => ShuAllocationType::create([
                'cooperative_id' => null,
                'name' => $code,
                'code' => $code,
                'allocation_type' => 'wajib',
                'order' => 1,
            ])->id,
            'is_active' => true,
            'percentage' => $percentage,
            'order' => 1,
        ]);
    }

    $type = fn (string $name, bool $counted): SavingType => SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => $name,
        'code' => 'T'.uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
        'counts_for_shu_capital' => $counted,
    ]);
    $wajib = $type('Simpanan Wajib', true);
    $type('Simpanan Sukarela', false);

    $this->members = collect(['Anggota Satu' => 300_000, 'Anggota Dua' => 100_000])
        ->map(function (int $balance, string $name) use ($wajib): Member {
            $member = Member::create([
                'cooperative_id' => $this->cooperative->id,
                'full_name' => $name,
                'member_number' => 'M-'.uniqid(),
                'membership_status' => 'active',
                'phone' => '0812'.random_int(10000000, 99999999),
            ]);

            SavingAccount::updateOrCreate(
                ['member_id' => $member->id, 'saving_type_id' => $wajib->id],
                [
                    'cooperative_id' => $this->cooperative->id,
                    'account_number' => 'SA-'.uniqid(),
                    'balance' => $balance,
                    'total_deposits' => $balance,
                    'total_withdrawals' => 0,
                ],
            );

            return $member;
        })
        ->values();

    $this->listPage = function () {
        Filament::setCurrentPanel(Filament::getPanel('koperasi'));
        Filament::setTenant($this->cooperative, isQuiet: true);
        $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
        Gate::before(fn (): bool => true);

        return Livewire::test(ListShuPeriods::class);
    };
});

it('menampilkan angka pratinjau yang sama dengan hasil pembagian tanpa menyimpan apa pun', function (): void {
    $preview = app(ShuDistributionService::class)->preview($this->period);

    expect(ShuDistribution::count())->toBe(0)
        ->and($this->period->fresh()->status)->toBe('calculated')
        ->and($preview['members'][$this->members[0]->id]['jasa_modal'])->toBe(450000.0);

    app(ShuDistributionService::class)->distributeShu($this->period);

    foreach (ShuDistribution::all() as $distribution) {
        expect((float) $distribution->jasa_modal_amount)->toBe($preview['members'][$distribution->member_id]['jasa_modal']);
    }
});

it('mencatat aturan yang dipakai dan tidak berubah saat pengaturan diganti', function (): void {
    app(ShuDistributionService::class)->distributeShu($this->period);
    $this->setting->update(['capital_balance_method' => ShuCapitalBalanceMethod::MonthlyAverage]);
    SavingType::query()->update(['counts_for_shu_capital' => true]);

    $rules = $this->period->fresh()->distribution_rules;

    expect($rules['capital_balance_method'])->toBe('period_end')
        ->and($rules['counted_saving_types'])->toBe(['Simpanan Wajib'])
        ->and($rules['excluded_saving_types'])->toBe(['Simpanan Sukarela'])
        ->and((float) $rules['jasa_modal_percentage'])->toBe(60.0);

    $html = view('filament.resources.shu-periods.components.allocation-summary', [
        'record' => $this->period->fresh(),
        'allocations' => collect(),
    ])->render();

    expect($html)->toContain('Aturan Pembagian')->toContain('Saldo akhir periode');
});

it('membuka pratinjau dari daftar periode sebelum dibagikan', function (): void {
    ($this->listPage)()
        ->mountAction(TestAction::make('preview-shu')->table($this->period))
        ->assertMountedActionModalSee(['Anggota Satu', 'Saldo akhir periode', 'Simpanan Sukarela']);
});

it('menjelaskan di pratinjau bila pengaturan alokasi belum lengkap', function (): void {
    $this->setting->update(['is_active' => false]);

    ($this->listPage)()
        ->mountAction(TestAction::make('preview-shu')->table($this->period))
        ->assertMountedActionModalSee('Pengaturan alokasi SHU belum dibuat');
});
