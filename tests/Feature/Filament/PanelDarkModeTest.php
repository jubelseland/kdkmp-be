<?php

use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;

test('every panel supports dark mode but opens in light mode by default', function () {
    $panels = Filament::getPanels();

    expect($panels)->toHaveCount(6);

    foreach ($panels as $id => $panel) {
        expect($panel->hasDarkMode())->toBeTrue("dark mode panel {$id}")
            ->and($panel->getDefaultThemeMode())->toBe(ThemeMode::Light, "tema bawaan panel {$id}");
    }
});

test('the shell stylesheet and tenant names have dark variants', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))
        ->toContain('.dark .fi-body {')
        ->toContain('.dark .app-sidebar-search {')
        ->toContain('.dark .fi-body-has-topbar .fi-tenant-menu-trigger-tenant-name');

});
