<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\HealthCategory;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesKkpkkFilters;
use App\Services\Pimpinan\KkpkkOverviewService;
use Filament\Widgets\ChartWidget;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanKkpkkCategoryChart extends ChartWidget
{
    use HasSkeletonPlaceholder;
    use ResolvesKkpkkFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Proporsi hasil penilaian';

    protected ?string $description = 'Komposisi KDKMP dari Sehat hingga Tidak Sehat (skor gabungan).';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $summary = app(KkpkkOverviewService::class)->mvpSummary(...$this->kkpkkScope());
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
                    'label' => 'KDKMP',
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
