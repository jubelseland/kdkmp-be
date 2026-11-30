<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\MonitoringOverviewService;
use Filament\Widgets\ChartWidget;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanMonitoringCoverageChart extends ChartWidget
{
    use HasSkeletonPlaceholder;
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Cakupan monitoring per kecamatan';

    protected ?string $maxHeight = '360px';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'bar';
    }

    public function getDescription(): ?string
    {
        if ($this->resolvedPeriod() === null) {
            return 'Pilih periode di atas untuk melihat cakupan per kecamatan.';
        }

        $rows = $this->rows();

        if ($rows === []) {
            return 'Belum ada KDKMP yang dipetakan ke kecamatan.';
        }

        return 'Persentase KDKMP yang sudah dimonitor di tiap kecamatan pada periode terpilih.';
    }

    /**
     * @return list<array{district_id: int, district: string, total: int, done: int, percent_done: float}>
     */
    protected function rows(): array
    {
        return app(MonitoringOverviewService::class)->coverageByDistrict($this->resolvedPeriod());
    }

    protected function getData(): array
    {
        $rows = collect($this->rows())->take(12);

        return [
            'datasets' => [
                [
                    'label' => '% sudah dimonitor',
                    'data' => $rows->pluck('percent_done')->map(fn ($v) => round((float) $v, 1))->all(),
                    'backgroundColor' => '#ef4444',
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $rows->pluck('district')->all(),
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
                    'max' => 100,
                ],
            ],
        ];
    }
}
