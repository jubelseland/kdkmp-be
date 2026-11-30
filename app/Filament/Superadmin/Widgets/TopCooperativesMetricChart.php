<?php

namespace App\Filament\Superadmin\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Concerns\ResolvesActiveCooperativesFilters;
use App\Support\CooperativeActivityRanking;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Collection;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

abstract class TopCooperativesMetricChart extends ChartWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesActiveCooperativesFilters;

    protected ?CooperativeType $cooperativeType = CooperativeType::KDKMP;

    protected ?string $pollingInterval = null;

    /**
     * Satu chart per baris agar nama koperasi panjang punya ruang horizontal cukup.
     */
    protected int|string|array $columnSpan = 'full';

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
                    'barPercentage' => 0.8,
                    'categoryPercentage' => 0.9,
                ],
            ],
            'labels' => $rows->pluck('name')->all(),
        ];
    }

    /**
     * Ikuti pola Filament demo (Top Products by Revenue):
     * jangan set maxHeight / maintainAspectRatio false — aspect ratio default
     * membuat area chart cukup tinggi sehingga 10 balok tetap tebal.
     */
    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'bottom',
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'maxRotation' => 45,
                        'minRotation' => 45,
                    ],
                ],
                'y' => [
                    'ticks' => [
                        'autoSkip' => false,
                        'font' => [
                            'size' => 12,
                        ],
                    ],
                ],
            ],
        ];
    }
}
