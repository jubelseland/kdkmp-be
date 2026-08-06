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

    protected int|string|array $columnSpan = 1;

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
                ],
            ],
            'labels' => $rows
                ->pluck('name')
                ->map(fn (string $name): string => strlen($name) > 28 ? substr($name, 0, 28).'…' : $name)
                ->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
