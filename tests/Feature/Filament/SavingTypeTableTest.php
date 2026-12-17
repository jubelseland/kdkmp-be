<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingTypes\Pages\ListSavingTypes;
use App\Models\Cooperative;
use App\Models\SavingType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-tabel-simpanan-'.uniqid(),
        'name' => 'Koperasi Tabel Simpanan',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('menonaktifkan jenis simpanan hanya sesudah dikonfirmasi', function (): void {
    $action = TestAction::make('toggleActive')->table($this->type);

    Livewire::test(ListSavingTypes::class)->mountAction($action);

    expect($this->type->fresh()->is_active)->toBeTrue();

    Livewire::test(ListSavingTypes::class)->callAction($action);

    expect($this->type->fresh()->is_active)->toBeFalse();
});

it('menyembunyikan proses jasa bila koperasi tidak memberi jasa simpanan', function (): void {
    Livewire::test(ListSavingTransactions::class)->assertActionHidden('processInterest');

    $this->type->update(['interest_rate' => 6]);

    Livewire::test(ListSavingTransactions::class)->assertActionVisible('processInterest');
});
