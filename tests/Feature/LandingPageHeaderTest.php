<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

/**
 * Tag <img> yang memuat berkas tertentu di sebuah potongan HTML.
 *
 * @return array<int, string>
 */
function imageTagsFor(string $html, string $file): array
{
    preg_match_all('/<img\b[^>]*'.preg_quote($file, '/').'[^>]*>/', $html, $matches);

    return $matches[0];
}

test('images visible on first paint are not lazy loaded', function (string $file) {
    $html = Blade::render('<x-landing.hero.section />');

    expect(imageTagsFor($html, $file))->toHaveCount(1)
        ->and(imageTagsFor($html, $file)[0])->not->toContain('loading="lazy"');
})->with([
    'pengukuhan-penyerahan-panji.webp',
]);

test('shared logo and badge stay lazy by default', function (string $component) {
    expect(Blade::render($component))->toContain('loading="lazy"');
})->with([
    '<x-landing.simkopdes.logo />',
    '<x-landing.download.play-store-badge />',
]);

test('navbar shows the DIGIKOP mark in a compact size that clears the menu', function () {
    $html = $this->withoutVite()->get(route('home'))->assertOk()->getContent();

    expect(imageTagsFor($html, 'logo-digikop-mark-putih.svg'))->not->toBeEmpty()
        ->and(imageTagsFor($html, 'logo-digikop-mark.svg'))->not->toBeEmpty()
        ->and($html)->toContain('h-9 w-auto sm:h-10');
});
