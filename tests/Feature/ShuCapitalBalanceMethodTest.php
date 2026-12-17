<?php

use App\Enums\CooperativeType;
use App\Enums\ShuCapitalBalanceMethod;
use App\Filament\Resources\ShuAllocationSettings\Pages\EditShuAllocationSetting;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\ShuDistributionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-saldo-'.uniqid(),
        'name' => 'Koperasi SHU Saldo',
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

    foreach (['jasa_modal', 'jasa_usaha'] as $order => $code) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $this->setting->id,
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

    $savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-SHU',
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    // Saldo sekarang beserta riwayatnya; saldo tanpa riwayat dianggap sudah ada sejak awal.
    $this->saver = function (int $balance, array $history = []) use ($savingType, $paymentMethod): Member {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => 'Penyimpan '.uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        $account = SavingAccount::updateOrCreate(
            ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
            [
                'cooperative_id' => $this->cooperative->id,
                'account_number' => 'SA-'.uniqid(),
                'balance' => $balance,
                'total_deposits' => $balance,
                'total_withdrawals' => 0,
            ],
        );

        SavingTransaction::withoutEvents(function () use ($history, $account, $paymentMethod): void {
            foreach ($history as [$date, $type, $amount, $status]) {
                SavingTransaction::create([
                    'cooperative_id' => $this->cooperative->id,
                    'saving_account_id' => $account->id,
                    'payment_method_id' => $paymentMethod->id,
                    'transaction_type' => $type,
                    'amount' => $amount,
                    'balance_before' => 0,
                    'balance_after' => 0,
                    'confirmation_status' => $status,
                    'reference_number' => 'TRX'.uniqid(),
                    'transaction_date' => $date,
                ]);
            }
        });

        return $member;
    };

    $this->distribute = fn () => app(ShuDistributionService::class)->distributeShu($this->period->fresh());

    $this->jasaModal = fn (Member $member): float => (float) ShuDistribution::query()
        ->where('member_id', $member->id)
        ->value('jasa_modal_amount');
});

it('memakai saldo akhir periode secara bawaan', function (): void {
    $steady = ($this->saver)(12_000_000);
    // Ditarik sesudah periode: saldo sekarang nol, tetapi pada 31 Desember masih 12 juta.
    $leftLater = ($this->saver)(0, [['2026-01-10', 'penarikan', 12_000_000, 'confirmed']]);
    // Disetor sesudah periode: tidak dihitung.
    $joinedLater = ($this->saver)(8_000_000, [['2026-01-05', 'sukarela', 8_000_000, 'confirmed']]);

    ($this->distribute)();

    expect($this->setting->refresh()->capital_balance_method)->toBe(ShuCapitalBalanceMethod::PeriodEnd)
        ->and(($this->jasaModal)($steady))->toBe(250000.0)
        ->and(($this->jasaModal)($leftLater))->toBe(250000.0)
        ->and(ShuDistribution::where('member_id', $joinedLater->id)->exists())->toBeFalse();
});

it('membagi menurut rata-rata saldo akhir bulan bila koperasi memilihnya', function (): void {
    $this->setting->update(['capital_balance_method' => ShuCapitalBalanceMethod::MonthlyAverage]);
    $steady = ($this->saver)(12_000_000);
    $lastMinute = ($this->saver)(12_000_000, [
        ['2025-12-10', 'sukarela', 12_000_000, 'confirmed'],
        ['2025-03-01', 'sukarela', 99_000_000, 'rejected'],
    ]);

    ($this->distribute)();

    // Rata-rata: 12 juta berbanding 1 juta.
    expect(($this->jasaModal)($steady))->toEqualWithDelta(461538.46, 1)
        ->and(($this->jasaModal)($lastMinute))->toEqualWithDelta(38461.54, 1);
});

it('menyimpan pilihan dasar saldo dari form pengaturan alokasi', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);

    Livewire::test(EditShuAllocationSetting::class, ['record' => $this->setting->getRouteKey()])
        ->fillForm(['capital_balance_method' => ShuCapitalBalanceMethod::MonthlyAverage->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->setting->refresh()->capital_balance_method)->toBe(ShuCapitalBalanceMethod::MonthlyAverage);
});
