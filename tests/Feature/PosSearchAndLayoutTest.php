<?php

use Illuminate\Support\Facades\File;

test('cashier has one field for scanning and searching', function () {
    $view = File::get(resource_path('views/livewire/pos.blade.php'));

    expect($view)
        ->toContain('id="pos-search"')
        ->toContain('x-on:keydown.enter.prevent="submit()"')
        ->toContain('submitSearch(value)')
        ->not->toContain('id="barcode"')
        ->not->toContain("wire:model='barcode'");
});

test('cashier header keeps the ids used by full screen and printer scripts', function () {
    expect(File::get(resource_path('views/filament/layouts/layout.blade.php')))
        ->toContain('id="full-screen"')
        ->toContain('id="connect-button"');
});

test('both panel themes load the cashier stylesheet', function (string $theme) {
    expect(File::get(resource_path("css/filament/{$theme}/theme.css")))
        ->toContain('@import "../shared/pos.css";');
})->with(['admin', 'koperasi']);

test('cashier uses the panel theme instead of its own fonts and stylesheets', function () {
    $page = File::get(resource_path('views/filament/pages/pos.blade.php'));
    $view = File::get(resource_path('views/livewire/pos.blade.php'));

    expect($page)->not->toContain('fonts.googleapis.com')
        ->not->toContain('font-awesome')
        ->not->toContain('@vite')
        ->and($view)->not->toContain('Poppins')
        ->not->toContain('gradient')
        ->not->toContain('<svg');

    foreach (['admin', 'koperasi'] as $theme) {
        expect(File::get(resource_path("css/filament/{$theme}/theme.css")))
            ->toContain("@source '../../../../resources/views/livewire/**/*';");
    }
});

test('cashier header shows clock, printer status, back button and user menu', function () {
    expect(File::get(resource_path('views/filament/layouts/layout.blade.php')))
        ->toContain('app-pos-clock')
        ->toContain('Printer terputus')
        ->toContain('Printer siap')
        ->not->toContain('Printer Online')
        ->toContain('<x-filament-panels::user-menu :position="\Filament\Enums\UserMenuPosition::Topbar" />')
        ->not->toContain('<x-filament-panels::logo />')
        ->not->toContain('app-pos-bar-logo')
        ->toContain("@include('filament.topbar.simkopdes-integration')")
        ->toContain('Kembali');
});

test('cashier header keeps the back button next to the user menu', function () {
    $header = File::get(resource_path('views/filament/layouts/layout.blade.php'));

    expect(strpos($header, 'Kembali'))->toBeGreaterThan(strpos($header, 'id="full-screen"'))
        ->toBeLessThan(strpos($header, 'app-pos-user'));
});

test('printer script announces its connection state to the header', function () {
    expect(File::get(public_path('js/printer-thermal.js')))->toContain('pos-printer');
});

test('cashier has no camera scanner', function () {
    expect(File::get(resource_path('views/livewire/pos.blade.php')))
        ->not->toContain('toggle-scanner')
        ->not->toContain('scanner-modal-component')
        ->and(File::get(resource_path('views/filament/pages/pos.blade.php')))
        ->not->toContain('html5-qrcode');
});

test('cashier picks the buyer type with a switch and a searchable member list', function () {
    expect(File::get(resource_path('views/livewire/pos.blade.php')))
        ->toContain('Tipe pembeli')
        ->toContain('x-on:click="useGeneral()"')
        ->toContain('x-on:click="useMember()"')
        ->toContain('Cari & pilih anggota koperasi...')
        ->toContain('x-text="m.number"')
        ->not->toContain('m.phone')
        ->not->toContain('Pembeli / anggota');
});

test('cashier member list opens only when its field is used', function () {
    expect(File::get(resource_path('views/livewire/pos.blade.php')))
        ->toContain('x-on:click="openList()"')
        ->not->toContain('x-on:focus="open = true')
        ->not->toContain('this.$refs.memberSearch.focus()');
});

test('cashier empty states fill the product area', function () {
    expect(substr_count(File::get(resource_path('views/livewire/pos.blade.php')), 'class="app-pos-empty-full"'))->toBe(2)
        ->and(File::get(resource_path('css/filament/shared/pos.css')))->toContain('.app-pos-empty-full');
});

test('cash amounts can be picked with the keyboard in both cashier screens', function (string $view) {
    expect(File::get(resource_path($view)))->toContain('x-on:keydown.window="posQuickCashKeys($event, $el)"')
        ->and(File::get(public_path('js/pos-offline-screen.js')))->toContain('function posQuickCashKeys(event, box)');
})->with(['views/livewire/pos.blade.php', 'views/filament/pos/offline-screen.blade.php']);
