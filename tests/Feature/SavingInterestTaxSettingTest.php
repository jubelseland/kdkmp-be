<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingTypes\Pages\ListSavingTypes;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingInterestService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-15 10:00:00');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-pajak-jasa-'.uniqid(),
        'name' => 'Koperasi Pajak Jasa',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 0,
        'is_active' => true,
        'interest_rate' => 12,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Besar',
        'member_number' => 'M-'.uniqid(),
        'membership_status' => 'active',
        'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    SavingAccount::updateOrCreate(
        ['member_id' => $this->member->id, 'saving_type_id' => $type->id],
        [
            'cooperative_id' => $this->cooperative->id,
            'account_number' => 'SA-'.uniqid(),
            'balance' => 30_000_000,
            'total_deposits' => 30_000_000,
            'total_withdrawals' => 0,
        ],
    );

    $this->preview = fn (): array => app(SavingInterestService::class)
        ->preview($this->cooperative->id, CarbonImmutable::parse('2026-02-01'));
});

it('memotong pajak secara bawaan', function (): void {
    expect(($this->preview)()['members'][$this->member->id]['tax'])->toBe(30_000.0);
});

it('tidak memotong pajak bila koperasi mematikannya', function (): void {
    $this->cooperative->update(['withholds_saving_interest_tax' => false]);

    $preview = ($this->preview)();

    expect($preview['tax_enabled'])->toBeFalse()
        ->and($preview['members'][$this->member->id])->toMatchArray(['gross' => 300000.0, 'tax' => 0.0, 'net' => 300000.0]);
});

it('menyimpan pilihan pajak dari halaman jenis simpanan', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);

    Livewire::test(ListSavingTypes::class)
        ->callAction('interestTax', ['withholds_saving_interest_tax' => false])
        ->assertHasNoActionErrors();

    expect($this->cooperative->fresh()->withholds_saving_interest_tax)->toBeFalse();
});
