<?php

namespace App\Filament\Superadmin\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Concerns\ResolvesActiveCooperativesFilters;
use App\Support\CooperativeActivityRanking;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Collection;

abstract class TopCooperativesMetricChart extends ChartWidget
{
    use InteractsWithPageFilters;
    use ResolvesActiveCooperativesFilters;

    protected static bool $isLazy = false;

    protected ?CooperativeType $cooperativeType = CooperativeType::KDKMP;

    protected ?string $pollingInterval = null;

    /**
     * Satu chart per baris agar nama koperasi panjang punya ruang horizontal cukup.
     */
    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '380px';

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    abstract protected function ranking(CooperativeActivityRanking $ranking): Collection;

    abstract protected function datasetLabel(): string;

    protected function chartColor(): string
    {
        return '#dc2626';
    }

    protected function getData(): array
    {
        $rows = $this->ranking(app(CooperativeActivityRanking::class));

        return [
            'datasets' => [
                [
                    'label' => $this->datasetLabel(),
                    'data' => $rows->pluck('value')->all(),
                    'backgroundColor' => $this->chartColor(),
                    'barPercentage' => 0.75,
                    'categoryPercentage' => 0.85,
                ],
            ],
            // Satu baris per label — multi-line array membuat tick tumpang tindih di Chart.js.
            'labels' => $rows->pluck('name')->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'maintainAspectRatio' => false,
            'layout' => [
                'padding' => [
                    'left' => 4,
                    'right' => 12,
                    'top' => 4,
                    'bottom' => 4,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                ],
                'y' => [
                    'ticks' => [
                        'autoSkip' => false,
                        'crossAlign' => 'far',
                        'font' => [
                            'size' => 12,
                        ],
                    ],
                ],
            ],
        ];
    }
}
