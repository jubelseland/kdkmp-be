<?php

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\File;

test('every panel loads the scrollbar autohide script once', function () {
    $html = FilamentView::renderHook(PanelsRenderHook::BODY_END)->toHtml();

    expect($html)
        ->toContain('data-navigate-once')
        ->toContain('app-is-scrolling');
});

test('stat accent follows the panel colour from the shared stylesheet', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))
        ->toContain('border-left: 3px solid var(--primary-600) !important;');

    expect(File::get(resource_path('css/filament/admin/theme.css')))
        ->not->toContain('.fi-wi-stats-overview-stat');
});

test('wide tables keep a visible scrollbar', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))
        ->toContain('.fi-body-has-topbar .fi-ta-content-ctn::-webkit-scrollbar-thumb');
});

test('uncontained sections cannot grow wider than the page', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))
        ->toContain('grid-template-columns: minmax(0, 1fr);');
});
