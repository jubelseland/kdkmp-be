<?php

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Pages\SimkopdesIntegratedCooperatives;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['simkopdes.enabled' => true]);
});

it('mengizinkan superadmin mengakses halaman koperasi terintegrasi simkopdes', function (): void {
    $user = User::factory()->create(['cooperative_id' => null]);

    Auth::login($user);

    expect(SimkopdesIntegratedCooperatives::canAccess())->toBeTrue();
});

it('menolak admin koperasi dari halaman koperasi terintegrasi simkopdes', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-deny-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Deny',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Auth::login($user);

    expect(SimkopdesIntegratedCooperatives::canAccess())->toBeFalse();
});

it('menyembunyikan halaman saat simkopdes dimatikan', function (): void {
    config(['simkopdes.enabled' => false]);

    $user = User::factory()->create(['cooperative_id' => null]);
    Auth::login($user);

    expect(SimkopdesIntegratedCooperatives::canAccess())->toBeFalse();
});

it('menampilkan hanya koperasi yang sudah terverifikasi partnership', function (): void {
    $suffix = uniqid();

    $integrated = Cooperative::create([
        'village_id' => null,
        'slug' => 'integrated-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Terintegrasi '.$suffix,
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'simkopdes_partnership_verified_at' => now(),
    ]);

    $notIntegrated = Cooperative::create([
        'village_id' => null,
        'slug' => 'not-integrated-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Belum Integrasi '.$suffix,
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'simkopdes_partnership_verified_at' => null,
    ]);

    $user = User::factory()->create(['cooperative_id' => null]);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($user);

    Livewire::test(SimkopdesIntegratedCooperatives::class)
        ->assertSuccessful()
        ->assertSee('Koperasi Terintegrasi SIMKOPDES')
        ->assertCanSeeTableRecords([$integrated])
        ->assertCanNotSeeTableRecords([$notIntegrated]);
});
