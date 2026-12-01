<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Paket Filament dan namespace terjemahannya. Kunci yang belum ada di paket `id`
 * dilengkapi di lang/vendor/{namespace}/id agar tidak tampil sebagai kunci mentah.
 *
 * @return array<string, string>
 */
function filamentTranslationNamespaces(): array
{
    return [
        'actions' => 'filament-actions',
        'filament' => 'filament-panels',
        'forms' => 'filament-forms',
        'infolists' => 'filament-infolists',
        'notifications' => 'filament-notifications',
        'query-builder' => 'filament-query-builder',
        'schemas' => 'filament-schemas',
        'support' => 'filament',
        'tables' => 'filament-tables',
        'widgets' => 'filament-widgets',
    ];
}

it('menerjemahkan semua teks bawaan Filament ke Bahasa Indonesia', function (string $package, string $namespace) {
    app()->setLocale('id');

    $englishDirectory = base_path("vendor/filament/{$package}/resources/lang/en");

    $missing = collect(File::allFiles($englishDirectory))
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php')
        ->flatMap(function (SplFileInfo $file) use ($englishDirectory, $namespace): array {
            $group = str($file->getPathname())
                ->after($englishDirectory.DIRECTORY_SEPARATOR)
                ->beforeLast('.php')
                ->replace(DIRECTORY_SEPARATOR, '/')
                ->toString();

            return collect(Arr::dot(File::getRequire($file->getPathname())))
                ->keys()
                ->map(fn (string $key): string => "{$namespace}::{$group}.{$key}")
                ->all();
        })
        ->reject(fn (string $key): bool => trans()->hasForLocale($key, 'id'))
        ->values()
        ->all();

    expect($missing)->toBe([]);
})->with(fn (): array => collect(filamentTranslationNamespaces())
    ->map(fn (string $namespace, string $package): array => [$package, $namespace])
    ->all());

it('mengisi kunci yang tampil di tabel dan tetap memakai terjemahan bawaan paket', function () {
    app()->setLocale('id');

    expect(__('filament-tables::table.columns.icon.boolean.true'))->toBe('Ya')
        ->and(__('filament-tables::table.columns.icon.boolean.false'))->toBe('Tidak')
        ->and(__('filament::components/loading-section.label'))->toBe('Memuat...')
        ->and(__('filament::components/copyable.messages.copied'))->toBe('Berhasil disalin')
        ->and(__('filament-forms::components.select.no_options_message'))->toBe('Tidak ada opsi yang tersedia.')
        ->and(__('filament-tables::table.reordering.position', ['label' => 'Kas', 'position' => 2, 'count' => 5]))
        ->toBe('Kas, posisi 2 dari 5.');
});
