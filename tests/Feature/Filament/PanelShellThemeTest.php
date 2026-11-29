<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;

test('both panel themes share the shell stylesheet and set a dark frame colour', function (string $theme, string $colour) {
    $css = File::get(resource_path("css/filament/{$theme}/theme.css"));

    expect($css)
        ->toContain('@import "../shared/shell.css";')
        ->toContain("--app-shell-color: {$colour};");
})->with([
    'merah tua' => ['admin', '#450a0a'],
    'ungu tua' => ['koperasi', '#2e1065'],
]);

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
    $css = File::get(resource_path('css/filament/shared/shell.css'));

    preg_match_all('/^\s*(\.fi-[^{,]*)\{/m', $css, $matches);

    $unscoped = collect($matches[1])
        ->map(fn (string $selector): string => trim($selector))
        ->reject(fn (string $selector): bool => $selector === '.fi-body' || str_contains($selector, '.fi-body-has-topbar'));

    expect($matches[1])->not->toBeEmpty()
        ->and($unscoped->all())->toBe([]);
});
