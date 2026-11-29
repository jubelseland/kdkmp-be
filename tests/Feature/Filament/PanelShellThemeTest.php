<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;

function shellCss(): string
{
    return File::get(resource_path('css/filament/shared/shell.css'));
}

test('both panel themes share the shell stylesheet', function (string $theme) {
    expect(File::get(resource_path("css/filament/{$theme}/theme.css")))
        ->toContain('@import "../shared/shell.css";');
})->with(['admin', 'koperasi']);

test('themes never set panel colours globally because both stay loaded after switching panels', function (string $theme) {
    expect(File::get(resource_path("css/filament/{$theme}/theme.css")))
        ->not->toContain('--app-shell-color')
        ->not->toContain('.fi-tenant-menu-trigger-tenant-name')
        ->not->toMatch('/\.fi-topbar\s*\{/');
})->with(['admin', 'koperasi']);

test('the frame colour follows the panel class on the body', function () {
    preg_match('/((?:\.fi-body\.fi-panel-[a-z-]+,?\s*)+)\{\s*--app-shell-color: #2e1065;/', shellCss(), $matches);
    preg_match_all('/fi-panel-([a-z-]+)/', $matches[1] ?? '', $violet);

    $violetThemePanels = collect(Filament::getPanels())
        ->filter(fn ($panel): bool => str_contains(
            (new ReflectionProperty($panel, 'viteTheme'))->getValue($panel),
            '/koperasi/',
        ))
        ->keys()
        ->sort()
        ->values()
        ->all();

    expect(collect($violet[1])->sort()->values()->all())->toBe($violetThemePanels)
        ->and(shellCss())->toContain('--app-shell-color: #450a0a;');
});

test('every panel uses a theme that includes the shell', function () {
    $themes = collect(Filament::getPanels())
        ->map(fn ($panel): string => (new ReflectionProperty($panel, 'viteTheme'))->getValue($panel))
        ->values()
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($themes)->toBe([
        'resources/css/filament/admin/theme.css',
        'resources/css/filament/koperasi/theme.css',
    ]);
});

test('shell rules never apply to pages without a top bar', function () {
    preg_match_all('/^\s*(\.fi-[^{,]*)[{,]/m', shellCss(), $matches);

    $unscoped = collect($matches[1])
        ->map(fn (string $selector): string => trim($selector))
        ->reject(fn (string $selector): bool => $selector === '.fi-body'
            || str_starts_with($selector, '.fi-body.fi-panel-')
            || str_contains($selector, '.fi-body-has-topbar'));

    expect($matches[1])->not->toBeEmpty()
        ->and($unscoped->all())->toBe([]);
});
