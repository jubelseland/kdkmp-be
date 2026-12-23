<?php

use Illuminate\Support\Facades\File;

/**
 * Collect every static `assets/...` image path referenced from Blade views and PHP code.
 *
 * @return array<string, list<string>> asset path => files that reference it
 */
function referencedPublicAssets(): array
{
    $references = [];

    $files = collect([resource_path('views'), app_path()])
        ->flatMap(fn (string $directory): array => File::allFiles($directory))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.php'));

    foreach ($files as $file) {
        preg_match_all(
            '#assets/[A-Za-z0-9_\-/]+\.(?:png|jpe?g|webp|svg|ico|gif)#',
            File::get($file->getPathname()),
            $matches,
        );

        foreach (array_unique($matches[0]) as $assetPath) {
            $references[$assetPath][] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    ksort($references);

    return $references;
}

test('every referenced public asset exists', function () {
    $missing = collect(referencedPublicAssets())
        ->reject(fn (array $usedIn, string $assetPath): bool => File::exists(public_path($assetPath)))
        ->map(fn (array $usedIn, string $assetPath): string => $assetPath.' (dipakai di '.implode(', ', $usedIn).')')
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('public image assets stay lightweight', function () {
    $maxBytes = 250 * 1024;

    $oversized = collect(File::allFiles(public_path('assets')))
        ->filter(fn (SplFileInfo $file): bool => $file->getSize() > $maxBytes)
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname().' ('.round($file->getSize() / 1024).' KB)')
        ->values()
        ->all();

    expect($oversized)->toBe([]);
});

test('favicons are small raster files', function (string $path, int $maxBytes) {
    expect(File::exists(public_path($path)))->toBeTrue()
        ->and(File::size(public_path($path)))->toBeLessThan($maxBytes);
})->with([
    ['favicon.ico', 16 * 1024],
    ['apple-touch-icon.png', 64 * 1024],
    ['assets/icons/favicon-digikop.ico', 16 * 1024],
    ['assets/icons/favicon-digikop-32.png', 8 * 1024],
    ['assets/icons/favicon-digikop-192.png', 64 * 1024],
    ['assets/icons/apple-touch-icon-digikop.png', 64 * 1024],
]);

test('login page links the lightweight favicons', function () {
    $this->get(route('login'))
        ->assertSuccessful()
        ->assertSee('assets/icons/favicon-digikop-32.png', false)
        ->assertSee('assets/icons/apple-touch-icon-digikop.png', false)
        ->assertDontSee('favicon-maskot.svg', false);
});
