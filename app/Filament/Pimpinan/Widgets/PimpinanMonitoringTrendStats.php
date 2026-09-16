<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\MonitoringOverviewService;
use Filament\Widgets\Widget;

class PimpinanMonitoringTrendStats extends Widget
{
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.monitoring-trend-stats';

    /**
     * @return array{
     *     available: bool,
     *     reason: ?string,
     *     current_period: ?array{id: int, label: string},
     *     previous_period: ?array{id: int, label: string},
     *     metrics: list<array{
     *         key: string,
     *         label: string,
     *         current: float|int,
     *         previous: float|int,
     *         delta: float|int,
     *         delta_percent: ?float,
     *         direction: 'up'|'down'|'flat'
     *     }>
     * }
     */
    protected function trends(): array
    {
        return app(MonitoringOverviewService::class)->trends(
            $this->resolvedPeriod(),
            $this->resolvedDistrictId(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $trends = $this->trends();
        $available = (bool) ($trends['available'] ?? false);

        $emptyMessage = match ($trends['reason'] ?? null) {
            'current_missing' => 'Data periode ini belum direkam. Minta petugas mengambil rekaman data triwulan (minimal 2 periode berurutan), lalu muat ulang halaman.',
            'previous_missing' => 'Data triwulan sebelumnya ('.($trends['previous_period']['label'] ?? '—').') belum direkam. Perlu dua periode berurutan agar tren muncul.',
            'no_previous' => 'Belum ada triwulan sebelumnya untuk dibandingkan. Pilih periode yang punya triwulan sebelumnya.',
            default => 'Pilih periode di bagian atas halaman. Perbandingan muncul setelah ada rekaman data dua triwulan berurutan.',
        };

        $comparisonLabel = null;
        if ($available && ($trends['previous_period'] ?? null)) {
            $comparisonLabel = ($trends['current_period']['label'] ?? '')
                .' dibanding '
                .($trends['previous_period']['label'] ?? '');
        }

        return [
            'available' => $available,
            'emptyMessage' => $emptyMessage,
            'comparisonLabel' => $comparisonLabel,
            'metrics' => $trends['metrics'] ?? [],
        ];
    }
}
