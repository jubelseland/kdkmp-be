<?php

use App\Models\User;
use App\Support\PanelSwitchMenu;
use BezhanSalleh\PanelSwitch\PanelSwitch;
use Filament\Facades\Filament;

it('menyusun panel dari tingkat pengawas ke pelaksana', function () {
    $this->actingAs(User::factory()->ops()->create());

    expect(array_keys(PanelSwitch::make()->getPanels()))
        ->toBe(['pimpinan', 'superadmin', 'superadmin-umum', 'admin', 'koperasi', 'ops']);
});

it('memakai nama panel yang ringkas dan menyebut Eksisting', function () {
    expect(PanelSwitch::make()->getLabels())->toBe([
        'pimpinan' => 'Dashboard Pimpinan',
        'superadmin' => 'Dinas · KDKMP',
        'superadmin-umum' => 'Dinas · Koperasi Eksisting',
        'admin' => 'Koperasi · KDKMP',
        'koperasi' => 'Koperasi · Eksisting',
        'ops' => 'Ops',
    ]);
});

it('hanya menampilkan kelompok yang punya panel dapat diakses', function () {
    $this->actingAs(User::factory()->dinas()->create());

    expect(array_keys(PanelSwitchMenu::group(PanelSwitch::make()->getPanels())))->toBe(['Dinas']);
});

it('tidak menyembunyikan panel yang belum masuk susunan menu', function () {
    expect(PanelSwitchMenu::sort(['baru', 'ops', 'admin']))->toBe(['admin', 'ops', 'baru'])
        ->and(PanelSwitchMenu::group(['baru' => '/baru']))->toBe(['Lainnya' => ['baru' => '/baru']]);
});

it('menampilkan menu berkelompok di halaman panel', function () {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    $this->withoutVite()
        ->get(Filament::getPanel('ops')->getUrl())
        ->assertOk()
        ->assertSeeInOrder([
            'panel-switch-group',
            'Dashboard Pimpinan',
            'Dinas · KDKMP',
            'Dinas · Koperasi Eksisting',
            'Koperasi · KDKMP',
            'Koperasi · Eksisting',
        ], escape: false);
});

it('menata judul kelompok di tema semua panel', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))->toContain('.panel-switch-group');
});
