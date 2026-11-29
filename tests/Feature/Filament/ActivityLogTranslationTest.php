<?php

use App\Livewire\ActivityLog\ActivityTrendChartWidget;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use MrAdder\FilamentLogger\Support\ActivityDisplay;
use MrAdder\FilamentLogger\Widgets\ActivityTrendChartWidget as PackageTrendChart;

it('menerjemahkan semua teks catatan aktivitas ke Bahasa Indonesia', function () {
    app()->setLocale('id');

    $english = Arr::dot(File::getRequire(base_path('vendor/mradder/filament-logger/resources/lang/en/filament-logger.php')));

    $missing = collect($english)
        ->keys()
        ->reject(fn (string $key): bool => trans()->hasForLocale("filament-logger::filament-logger.{$key}", 'id'))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('mempertahankan terjemahan bawaan paket dan mengisi placeholder', function () {
    app()->setLocale('id');

    expect(__('filament-logger::filament-logger.nav.log.label'))->toBe('Catatan Aktivitas')
        ->and(__('filament-logger::filament-logger.widget.overview.total_description', ['days' => 30]))->toBe('30 hari terakhir');
});

it('menamai tab, rentang waktu, dan panduan dalam Bahasa Indonesia', function () {
    $labels = [
        ...array_values(config('filament-logger.activity_filters.date_presets')),
        ...array_column(config('filament-logger.activity_filters.saved'), 'label'),
        ...array_column(config('filament-logger.activity_playbooks'), 'label'),
    ];

    expect($labels)->toContain('Semua Aktivitas', 'Risiko Tinggi', 'Gagal Masuk', 'Hari Ini')
        ->not->toContain('All Activity', 'High Risk', 'Failed Logins', 'Today');
});

it('menerjemahkan keterangan tabel yang belum ada di Filament', function () {
    app()->setLocale('id');

    expect(__('filament-tables::table.loading'))->toBe('Memuat...')
        ->and(trans_choice('filament-tables::table.result_count', 3, ['count' => 3]))->toBe('3 hasil')
        ->and(__('filament-tables::table.reorder_indicator'))->not->toStartWith('filament-tables::');
});

it('memakai legenda grafik Bahasa Indonesia', function () {
    $widgets = ActivityDisplay::resolveWidgets([
        PackageTrendChart::make(['days' => 30]),
    ]);

    expect($widgets[0]->widget)->toBe(ActivityTrendChartWidget::class)
        ->and($widgets[0]->getProperties())->toBe(['days' => 30]);

    $data = (new ReflectionMethod(ActivityTrendChartWidget::class, 'getData'))->invoke(new ActivityTrendChartWidget);

    expect($data['datasets'][0]['label'])->toBe('Aktivitas');
});
