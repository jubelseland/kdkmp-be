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
                ->map(fn (string $name): array|string => $this->formatAxisLabel($name))
                ->all(),
        ];
    }

    /**
     * Tampilkan nama lengkap; bungkus ke beberapa baris agar sumbu Y tetap terbaca.
     *
     * @return array<int, string>|string
     */
    protected function formatAxisLabel(string $name, int $maxCharsPerLine = 36): array|string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) <= $maxCharsPerLine) {
            return $name;
        }

        $words = preg_split('/\s+/u', $name) ?: [$name];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if ($current !== '' && mb_strlen($candidate) > $maxCharsPerLine) {
                $lines[] = $current;
                $current = $word;

                continue;
            }

            $current = $candidate;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return count($lines) > 1 ? $lines : ($lines[0] ?? $name);
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'maintainAspectRatio' => false,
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
                        'font' => [
                            'size' => 11,
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function getMaxHeight(): ?string
    {
        return '28rem';
    }
}
