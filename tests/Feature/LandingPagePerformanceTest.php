<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

test('public pages load no third party scripts or animation styles', function (string $route) {
    $html = $this->withoutVite()->get(route($route))->assertOk()->getContent();

    expect($html)
        ->not->toContain('unpkg.com')
        ->not->toContain('cdn.jsdelivr.net');
})->with(['home', 'news.index', 'privacy.policy', 'terms.of.service']);

test('public pages render a single title and a single copy of alpine', function (string $route) {
    $html = $this->withoutVite()->get(route($route))->assertOk()->getContent();

    expect(substr_count($html, '<title>'))->toBe(1)
        ->and(preg_match_all('/<script[^>]+src="[^"]*livewire(\.csp)?(\.min)?\.js/', $html))->toBe(1);
})->with(['home', 'news.index', 'privacy.policy', 'terms.of.service']);

test('pages outside the landing layout still render their title', function () {
    $html = $this->withoutVite()->get(route('login'))->assertOk()->getContent();

    expect(substr_count($html, '<title>'))->toBe(1);
});

test('remote placeholder images are requested at display size', function (string $file) {
    expect(File::get(base_path($file)))->not->toContain('w=3603');
})->with([
    'routes/web.php',
    'app/Http/Controllers/NewsController.php',
    'resources/views/components/landing/blog/three-column.blade.php',
]);

test('landing assets are built by vite so their urls are versioned', function () {
    expect(File::get(base_path('vite.config.js')))
        ->toContain('resources/css/landing.css')
        ->toContain('resources/js/landing.js');

    expect(public_path('css/landing.css'))->not->toBeFile()
        ->and(public_path('js/landing.js'))->not->toBeFile();
});
