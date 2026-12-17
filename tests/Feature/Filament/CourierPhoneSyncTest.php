<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Couriers\Pages\EditCourier;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
    Storage::fake('s3-proxy');
    Storage::disk('s3-proxy')->put('couriers/photos/uji.jpg', 'foto');
    Storage::disk('s3-proxy')->put('couriers/ktp/uji.jpg', 'ktp');

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-nomor-kurir',
        'name' => 'Koperasi Nomor Kurir',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->account = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'phone' => '6281200000001',
    ]);
    $this->account->forceFill(['phone_verified_at' => now()])->save();

    $this->courier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $this->account->id,
        'code' => 'KR-UJI',
        'name' => 'Kurir Uji',
        'nik' => '3200000000000001',
        'phone' => '081299999999',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B 1234 CD',
        'photo' => 'couriers/photos/uji.jpg',
        'ktp' => 'couriers/ktp/uji.jpg',
    ]);

    $this->actingAs(User::factory()->ops()->create(['status' => User::STATUS_APPROVED]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);
});

it('memakai nomor login untuk kurir yang punya akun', function (): void {
    expect($this->courier->phone)->toBe('6281200000001');

    $this->account->update(['phone' => '6281200000002']);

    expect($this->courier->fresh()->phone)->toBe('6281200000002');
});

it('mengubah nomor login dan mengulang verifikasi saat admin mengedit nomor kurir', function (): void {
    Livewire::test(EditCourier::class, ['record' => $this->courier->getRouteKey()])
        ->assertFormSet(['phone' => '6281200000001'])
        ->fillForm(['phone' => '081200000003'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->account->fresh()->phone)->toBe('6281200000003')
        ->and($this->account->fresh()->phone_verified_at)->toBeNull()
        ->and($this->courier->fresh()->phone)->toBe('6281200000003');
});

it('menolak nomor yang dipakai akun lain', function (): void {
    User::factory()->create(['phone' => '6281200000009']);

    Livewire::test(EditCourier::class, ['record' => $this->courier->getRouteKey()])
        ->fillForm(['phone' => '081200000009'])
        ->call('save')
        ->assertHasFormErrors(['phone']);

    expect($this->account->fresh()->phone)->toBe('6281200000001');
});
