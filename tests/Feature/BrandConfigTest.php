<?php

use App\Providers\Filament\KoperasiPanelProvider;
use App\Providers\Filament\OpsPanelProvider;
use App\Support\Brand;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

it('keeps the default look when no brand is chosen', function (string $provider, string $logo, array $color) {
    config(['brand.current' => 'default']);

    $panel = (new $provider(app()))->panel(Panel::make());

    expect($panel->getBrandLogo())->toBe(asset($logo))
        ->and($panel->getFavicon())->toBe(asset('assets/icons/favicon-maskot-32.png'))
        ->and($panel->getColors()['primary'])->toBe($color)
        ->and(Brand::shellColor())->toBeNull()
        ->and(Brand::showsSimkopdesBadge())->toBeTrue();
})->with([
    'koperasi' => [KoperasiPanelProvider::class, 'assets/logos/logo-dashboard-eksisting.png', Color::Violet],
    'ops' => [OpsPanelProvider::class, 'assets/logos/logo-dashboard-kdkmp.png', Color::Red],
]);

it('applies the DIGIKOP look to panels', function (string $provider) {
    config(['brand.current' => 'digikop']);

    $panel = (new $provider(app()))->panel(Panel::make());

    expect($panel->getBrandLogo())->toBe(asset('assets/logos/logo-digikop-mark-putih.svg'))
        ->and($panel->getFavicon())->toBe(asset('assets/icons/favicon-digikop-32.png'))
        ->and($panel->getColors()['primary'])->toBe(Color::hex('#0b3a6e'))
        ->and(Brand::shellColor())->toBe('#072845')
        ->and(Brand::showsSimkopdesBadge())->toBeFalse();
})->with([KoperasiPanelProvider::class, OpsPanelProvider::class]);

it('falls back to the default look for an unknown brand', function () {
    config(['brand.current' => 'salah-ketik']);

    expect(Brand::showsSimkopdesBadge())->toBeTrue()
        ->and(Brand::shellColor())->toBeNull();
});

it('overrides the frame colour only for a brand that sets one', function () {
    config(['brand.current' => 'default']);
    expect(FilamentView::renderHook(PanelsRenderHook::HEAD_END)->toHtml())->not->toContain('--app-shell-color');

    config(['brand.current' => 'digikop']);
    expect(FilamentView::renderHook(PanelsRenderHook::HEAD_END)->toHtml())
        ->toContain('html .fi-body.fi-body{--app-shell-color:#072845}');
});

it('closes no panel for the default brand', function () {
    config(['brand.current' => 'default']);

    foreach (['admin', 'koperasi', 'ops', 'pimpinan', 'superadmin', 'superadmin-umum'] as $panelId) {
        expect(Brand::closesPanel($panelId))->toBeFalse();
    }
});
