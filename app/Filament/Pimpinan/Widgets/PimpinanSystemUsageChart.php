<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\SystemUsageLevel;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanSystemUsageChart extends ChartWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Pemakaian sistem';

    protected ?string $description = 'Seberapa aktif KDKMP memakai SIMERAHPUTIH. Klik Peringatan di atas untuk melihat daftar yang belum punya akun.';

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
        $levels = $this->dashboardSummary()['usage_levels'] ?? [];

        $labels = [];
        $data = [];
        $colors = [];

        foreach (SystemUsageLevel::cases() as $level) {
            $labels[] = $level->label();
            $data[] = (int) ($levels[$level->value] ?? 0);
            $colors[] = match ($level->color()) {
                'danger' => '#ef4444',
                'warning' => '#f59e0b',
                'info' => '#3b82f6',
                'success' => '#22c55e',
                default => '#9ca3af',
            };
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
