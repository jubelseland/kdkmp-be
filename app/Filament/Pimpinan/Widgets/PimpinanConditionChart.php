<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\ConditionClassification;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanConditionChart extends ChartWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 3;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Proporsi pemetaan 4 warna';

    protected ?string $description = 'Komposisi KDKMP antar Prioritas, Perlu Pembinaan, Cukup, dan Baik.';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = [
        'md' => 1,
        'xl' => 1,
    ];

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $counts = $this->dashboardSummary()['condition_counts'] ?? [];

        $labels = [];
        $data = [];
        $colors = [];

        foreach (ConditionClassification::cases() as $level) {
            $labels[] = $level->label();
            $data[] = (int) ($counts[$level->value] ?? 0);
            $colors[] = $level->hexColor();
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
