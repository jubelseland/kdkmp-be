<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingTypes\Pages\CreateSavingType;
use App\Models\Cooperative;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
});

it('merestore jenis simpanan soft-deleted saat create ulang dengan code yang sama', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-saving-type-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Saving Type',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 5000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'is_auto_generate_monthly' => false,
        'description' => 'Lama',
        'is_active' => true,
    ]);

    $deleted->delete();

    expect(SavingType::query()->find($deleted->id))->toBeNull();
    expect(SavingType::withTrashed()->find($deleted->id)?->trashed())->toBeTrue();

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs($user);

    Livewire::test(CreateSavingType::class)
        ->fillForm([
            'name' => 'Simpanan Pokok',
            'code' => 'simpanan-pokok',
            'minimum_amount' => 10000,
            'is_mandatory' => true,
            'is_withdrawable' => false,
            'is_auto_generate_monthly' => false,
            'description' => 'Diperbarui',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $restored = SavingType::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('code', 'simpanan-pokok')
        ->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($deleted->id)
        ->and($restored->deleted_at)->toBeNull()
        ->and((float) $restored->minimum_amount)->toBe(10000.0)
        ->and($restored->description)->toBe('Diperbarui')
        ->and($restored->is_active)->toBeTrue();

    expect(
        SavingType::withTrashed()
            ->where('cooperative_id', $cooperative->id)
            ->where('code', 'simpanan-pokok')
            ->count()
    )->toBe(1);
});

it('menolak create jika jenis simpanan aktif dengan code yang sama sudah ada', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-saving-type-dup-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Saving Type Dup',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 5000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'is_auto_generate_monthly' => false,
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs($user);

    Livewire::test(CreateSavingType::class)
        ->fillForm([
            'name' => 'Simpanan Pokok',
            'code' => 'simpanan-pokok',
            'minimum_amount' => 10000,
            'is_mandatory' => true,
            'is_withdrawable' => false,
            'is_auto_generate_monthly' => false,
        ])
        ->call('create')
        ->assertHasFormErrors(['code']);

    expect(
        SavingType::query()
            ->where('cooperative_id', $cooperative->id)
            ->where('code', 'simpanan-pokok')
            ->count()
    )->toBe(1);
});
