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
    'logo-simkopdes-light.webp',
    'img-google-play.svg',
]);

test('shared logo and badge stay lazy by default', function (string $component) {
    expect(Blade::render($component))->toContain('loading="lazy"');
})->with([
    '<x-landing.simkopdes.logo />',
    '<x-landing.download.play-store-badge />',
]);

test('navbar logo shrinks where it would collide with the menu', function () {
    $html = $this->withoutVite()->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('class="h-12 w-auto sm:h-16 lg:h-12 xl:h-16"');
});
