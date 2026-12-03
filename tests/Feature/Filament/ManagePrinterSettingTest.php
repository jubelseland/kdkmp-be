<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\PrinterSettings\Pages\ManagePrinterSetting;
use App\Filament\Resources\PrinterSettings\PrinterSettingResource;
use App\Models\Cooperative;
use App\Models\PrinterSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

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

it('menampilkan panel Bluetooth dan formulir cara cetak', function () {
    $this->withoutVite()
        ->get(PrinterSettingResource::getUrl('index', panel: 'admin', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('Hubungkan Printer')
        ->assertSee('Test Cetak Bluetooth')
        ->assertSee('deviceName: localStorage', escape: false)
        ->assertSee('js/printer-thermal.js', escape: false)
        ->assertDontSee('@js(', escape: false)
        ->assertSee('Cara cetak bawaan')
        ->assertDontSee('Nama printer kabel');
});

it('menyimpan cara cetak dan nama printer kabel per koperasi', function () {
    Livewire::test(ManagePrinterSetting::class)
        ->assertSet('data.default_method', PrinterSetting::METHOD_BLUETOOTH)
        ->fillForm(['default_method' => PrinterSetting::METHOD_CABLE, 'cable_printer_name' => 'EPSON-KASIR'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Pengaturan printer tersimpan');

    $setting = PrinterSetting::sole();

    expect($setting->cooperative_id)->toBe($this->cooperative->id)
        ->and($setting->usesBluetoothByDefault())->toBeFalse()
        ->and($setting->cablePrinterName())->toBe('EPSON-KASIR');
});

it('memakai nilai bawaan bila belum ada setelan', function () {
    $setting = PrinterSetting::forCooperative($this->cooperative->id);

    expect($setting->exists)->toBeFalse()
        ->and($setting->usesBluetoothByDefault())->toBeTrue()
        ->and($setting->cablePrinterName())->toBe((string) config('pos.printer_name', 'POS-PRINTER'));
});

it('menolak cara cetak yang tidak dikenal', function () {
    Livewire::test(ManagePrinterSetting::class)
        ->fillForm(['default_method' => 'wifi'])
        ->call('save')
        ->assertHasFormErrors(['default_method']);

    expect(PrinterSetting::count())->toBe(0);
});

it('menampilkan nama printer kabel beserta tombol tesnya hanya untuk cara cetak kabel', function () {
    Livewire::test(ManagePrinterSetting::class)
        ->fillForm(['default_method' => PrinterSetting::METHOD_CABLE])
        ->assertFormFieldVisible('cable_printer_name')
        ->fillForm(['default_method' => PrinterSetting::METHOD_BLUETOOTH])
        ->assertFormFieldHidden('cable_printer_name');
});
