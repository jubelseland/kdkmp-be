<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Couriers\Pages\CreateCourier;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    Gate::before(fn (): bool => true);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-telepon-kurir',
        'name' => 'Koperasi Telepon Kurir',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->actingAs(User::factory()->ops()->create(['status' => User::STATUS_APPROVED]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);
});

it('menolak nomor HP kurir yang formatnya salah', function (string $phone): void {
    Livewire::test(CreateCourier::class)
        ->fillForm(['phone' => $phone])
        ->call('create')
        ->assertHasFormErrors(['phone']);
})->with(['12345', 'bukan nomor', '0215551234']);

it('menolak nomor terpakai saat membuat akun kurir baru', function (): void {
    User::factory()->create(['phone' => '6281234567890']);

    Livewire::test(CreateCourier::class)
        ->fillForm(['phone' => '081234567890', 'user' => ['name' => 'Baru', 'email' => 'baru@example.test']])
        ->call('create')
        ->assertHasFormErrors(['phone']);
});

it('tidak menolak nomor terpakai bila tidak membuat akun baru', function (): void {
    User::factory()->create(['phone' => '6281234567890']);

    Livewire::test(CreateCourier::class)
        ->fillForm(['phone' => '081234567890'])
        ->call('create')
        ->assertHasNoFormErrors(['phone']);
});

it('menerima nomor milik akun terhapus yang akan dipulihkan', function (): void {
    User::factory()->create(['phone' => '6281234567890', 'email' => 'lama@example.test'])->delete();

    Livewire::test(CreateCourier::class)
        ->fillForm(['phone' => '081234567890', 'user' => ['name' => 'Lama', 'email' => 'lama@example.test']])
        ->call('create')
        ->assertHasNoFormErrors(['phone']);
});

it('menerima nomor HP kurir yang valid', function (string $phone): void {
    Livewire::test(CreateCourier::class)
        ->fillForm(['phone' => $phone])
        ->call('create')
        ->assertHasNoFormErrors(['phone']);
})->with(['081234567890', '+62 812-3456-7890', '6281234567890']);
