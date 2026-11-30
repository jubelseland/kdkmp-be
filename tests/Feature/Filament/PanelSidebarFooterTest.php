<?php

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\File;

test('every panel renders the collapse toggle and menu search in the sidebar footer', function () {
    $html = FilamentView::renderHook(PanelsRenderHook::SIDEBAR_FOOTER)->toHtml();

    expect($html)
        ->toContain('aria-controls="fi-main-sidebar"')
        ->toContain('aria-label="Cari menu"')
        ->toContain('Menu tidak ditemukan');
});

test('the toggle moves out of the top bar and search reveals collapsed groups', function () {
    $css = File::get(resource_path('css/filament/shared/shell.css'));

    expect($css)
        ->toContain('.fi-topbar-collapse-sidebar-btn-ctn')
        ->toContain('.app-sidebar-searching .fi-sidebar-group-items[hidden]');
});
