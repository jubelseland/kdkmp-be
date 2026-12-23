<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\PrinterSettings\PrinterSettingResource;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Printer',
        'slug' => 'koperasi-printer',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
});

it('hanya menampilkan sambungan printer Bluetooth', function () {
    $this->withoutVite()
        ->get(PrinterSettingResource::getUrl('index', panel: 'admin', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('Hubungkan Printer')
        ->assertSee('Test Cetak Bluetooth')
        ->assertSee('deviceName: localStorage', escape: false)
        ->assertSee('js/printer-thermal.js', escape: false)
        ->assertDontSee('@js(', escape: false)
        ->assertDontSee('Cara cetak bawaan')
        ->assertDontSee('Nama printer kabel');
});
