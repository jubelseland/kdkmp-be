<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\HealthCategory;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\ChartWidget;

class PimpinanKkpkkCategoryChart extends ChartWidget
{
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Proporsi hasil penilaian';

    protected ?string $description = 'Komposisi baris skor indikator dari Sehat hingga Tidak Sehat.';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary($this->resolvedPeriod());
        $counts = $summary['category_counts'] ?? [];

        $labels = [];
        $data = [];
        $colors = [];

        foreach (HealthCategory::cases() as $category) {
            $labels[] = $category->label();
            $data[] = (int) ($counts[$category->value]['count'] ?? 0);
            $colors[] = $category->hexColor();
        }

        return [
            'datasets' => [
                [
                    'label' => 'Baris skor',
                    'data' => $data,
                    'backgroundColor' => $colors,
                    'borderWidth' => 0,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
            ],
            'cutout' => '55%',
        ];
    }
}
