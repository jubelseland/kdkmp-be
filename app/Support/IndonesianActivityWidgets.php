<?php

namespace App\Support;

use App\Livewire\ActivityLog\ActivityTrendChartWidget;
use App\Livewire\ActivityLog\HighRiskActionsChartWidget;
use App\Livewire\ActivityLog\TopEventsChartWidget;
use App\Livewire\ActivityLog\TopUsersChartWidget;
use Filament\Widgets\WidgetConfiguration;
use MrAdder\FilamentLogger\Widgets;

/**
 * Menukar grafik halaman Catatan Aktivitas dengan versi berlegenda Bahasa Indonesia.
 */
class IndonesianActivityWidgets
{
    private const REPLACEMENTS = [
        Widgets\ActivityTrendChartWidget::class => ActivityTrendChartWidget::class,
        Widgets\TopUsersChartWidget::class => TopUsersChartWidget::class,
        Widgets\TopEventsChartWidget::class => TopEventsChartWidget::class,
        Widgets\HighRiskActionsChartWidget::class => HighRiskActionsChartWidget::class,
    ];

    /**
     * @param  array<int, mixed>  $widgets
     * @return array<int, mixed>
     */
    public static function replace(array $widgets): array
    {
        return array_map(function (mixed $widget): mixed {
            if (! $widget instanceof WidgetConfiguration || ! isset(self::REPLACEMENTS[$widget->widget])) {
                return $widget;
            }

            return new WidgetConfiguration(self::REPLACEMENTS[$widget->widget], $widget->getProperties());
        }, $widgets);
    }
}
