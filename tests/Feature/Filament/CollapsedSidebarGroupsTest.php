<?php

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

test('sidebar groups are collapsed by script at the end of every panel navigation', function () {
    $html = FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_END)->toHtml();

    expect($html)
        ->toContain('filament:sidebar:collapsed_groups')
        ->toContain('kdmp:sidebar:seen_groups');
});

test('the active group is always opened and user choices are remembered', function () {
    $html = FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_END)->toHtml();

    expect($html)
        ->toContain("classList.contains('fi-active')")
        ->toContain('collapsed.delete(label)')
        ->toContain('! seen.has(label)')
        ->toContain('autoOpened.delete(label)');
});
