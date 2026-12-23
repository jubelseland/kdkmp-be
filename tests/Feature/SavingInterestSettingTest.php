<?php

use App\Enums\CooperativeType;
use App\Enums\SavingInterestBasis;
use App\Enums\SavingInterestPayout;
use App\Filament\Resources\SavingTypes\Pages\EditSavingType;
use App\Models\Cooperative;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingTypeService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-jasa-simpanan-'.uniqid(),
        'name' => 'Koperasi Jasa Simpanan',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    $this->editPage = function () {
        Filament::setCurrentPanel(Filament::getPanel('koperasi'));
        Filament::setTenant($this->cooperative, isQuiet: true);
        $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
        Gate::before(fn (): bool => true);

        return Livewire::test(EditSavingType::class, ['record' => $this->type->getRouteKey()]);
    };
});

it('tidak memberi jasa simpanan kecuali koperasi mengaturnya', function (): void {
    $type = $this->type->fresh();

    expect((float) $type->interest_rate)->toBe(0.0)
        ->and($type->interest_basis)->toBe(SavingInterestBasis::DailyAverage)
        ->and($type->interest_payout)->toBe(SavingInterestPayout::ToBalance);
});

it('menyimpan tarif, dasar hitung, dan cara bayar dari form', function (): void {
    ($this->editPage)()
        ->fillForm(['has_interest' => true])
        ->fillForm(['interest_rate' => 4.5])
        ->fillForm([
            'interest_basis' => SavingInterestBasis::LowestBalance->value,
            'interest_payout' => SavingInterestPayout::Cash->value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $type = $this->type->fresh();

    expect((float) $type->interest_rate)->toBe(4.5)
        ->and($type->interest_basis)->toBe(SavingInterestBasis::LowestBalance)
        ->and($type->interest_payout)->toBe(SavingInterestPayout::Cash);
});

it('menolak tarif di luar 0 sampai 100 persen', function (float $rate): void {
    ($this->editPage)()
        ->fillForm(['has_interest' => true])
        ->fillForm(['interest_rate' => $rate])
        ->call('save')
        ->assertHasFormErrors(['interest_rate']);
})->with([-1, 101]);

it('menyembunyikan isian jasa sampai toggle dinyalakan', function (): void {
    ($this->editPage)()
        ->assertFormSet(['has_interest' => false])
        ->assertFormFieldIsHidden('interest_rate')
        ->assertFormFieldIsHidden('interest_basis')
        ->assertFormFieldIsHidden('interest_payout')
        ->fillForm(['has_interest' => true])
        ->assertFormSet(['interest_rate' => null])
        ->assertFormFieldIsVisible('interest_rate')
        ->assertFormFieldIsVisible('interest_basis')
        ->assertFormFieldIsVisible('interest_payout')
        ->call('save')
        ->assertHasFormErrors(['interest_rate']);
});

it('menyalakan toggle untuk jenis yang sudah bertarif dan menyimpan 0 saat dimatikan', function (): void {
    $this->type->update(['interest_rate' => 6]);

    ($this->editPage)()
        ->assertFormSet(['has_interest' => true])
        ->fillForm(['has_interest' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $this->type->fresh()->interest_rate)->toBe(0.0);
});

it('memakai pengaturan baru saat jenis simpanan dipulihkan dari arsip', function (): void {
    $this->type->update(['interest_rate' => 12]);
    $this->type->delete();

    $restored = app(SavingTypeService::class)->createOrRestore([
        'code' => $this->type->code,
        'name' => 'Simpanan Sukarela',
        'minimum_amount' => 0,
    ], $this->cooperative->id)->savingType;

    expect((float) $restored->interest_rate)->toBe(0.0);
});
