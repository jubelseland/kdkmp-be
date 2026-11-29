<?php

use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendChart;
use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\StatsOverviewWidget;
use Illuminate\Support\Facades\File;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;
use MortalKiller\FilamentSkeletonLoading\SkeletonLoadingPlugin;

/**
 * Semua kelas widget statistik dan grafik milik aplikasi.
 *
 * @return array<int, class-string>
 */
function statAndChartWidgets(): array
{
    return collect(File::allFiles(app_path('Filament')))
        ->map(fn ($file): string => 'App\\Filament\\'.str($file->getRelativePathname())->beforeLast('.php')->replace(['/', '\\'], '\\'))
        ->filter(fn (string $class): bool => class_exists($class)
            && (is_subclass_of($class, StatsOverviewWidget::class) || is_subclass_of($class, ChartWidget::class)))
        ->values()
        ->all();
}

test('every panel registers the skeleton loading plugin', function () {
    $panels = Filament::getPanels();

    expect($panels)->toHaveCount(6);

    foreach ($panels as $id => $panel) {
        expect($panel->hasPlugin(SkeletonLoadingPlugin::ID))->toBeTrue("plugin panel {$id}");
    }
});

test('stat and chart widgets load lazily with a skeleton shaped like them', function () {
    $widgets = array_diff(statAndChartWidgets(), [PimpinanMonitoringTrendChart::class]);

    expect(count($widgets))->toBeGreaterThanOrEqual(27);

    foreach ($widgets as $widget) {
        expect(class_uses_recursive($widget))->toContain(HasSkeletonPlaceholder::class)
            ->and((new ReflectionProperty($widget, 'isLazy'))->getValue())->toBeTrue("lazy {$widget}");
    }
});

test('the trend chart that can render nothing is not lazy so no skeleton flashes', function () {
    expect((new ReflectionProperty(PimpinanMonitoringTrendChart::class, 'isLazy'))->getValue())->toBeFalse();
});

test('skeleton placeholders match the panel cards', function () {
    expect(File::get(resource_path('css/filament/shared/shell.css')))
        ->toContain('.fi-body-has-topbar .fsl-stat {');
});
