<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\MonitoringOverviewService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

class PimpinanMonitoringTrendChart extends ChartWidget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    /**
     * Sengaja tidak lazy: tanpa dua periode widget ini kosong, sehingga skeleton akan
     * tampil sesaat lalu menghilang.
     */
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 'full';

    public ?string $filter = 'members';

    public function render(): View
    {
        if ($this->series()['period_count'] < 2) {
            return view('filament.pimpinan.widgets.blank');
        }

        return parent::render();
    }

    protected function getFilters(): ?array
    {
        if ($this->series()['period_count'] < 1) {
            return null;
        }

        return [
            'members' => 'Anggota',
            'business_volume' => 'Volume usaha',
            'assets' => 'Aset',
            'capital' => 'Modal sendiri',
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string|Htmlable|null
    {
        $count = $this->series()['period_count'];

        if ($count < 1) {
            return 'Tren antar triwulan — belum tersedia';
        }

        if ($count < 2) {
            return 'Tren antar triwulan — data masih kurang';
        }

        return 'Tren antar triwulan';
    }

    public function getDescription(): ?string
    {
        $series = $this->series();

        if ($series['period_count'] < 1) {
            return 'Perbandingan antar triwulan belum bisa ditampilkan. Minta petugas mengambil rekaman data triwulan (minimal 2 periode), lalu muat ulang halaman ini.';
        }

        if ($series['period_count'] < 2) {
            return 'Baru ada data untuk '.$series['labels'][0].'. Perlu satu triwulan lagi agar garis tren muncul.';
        }

        return 'Perkembangan angka dari rekaman data triwulan (hingga 6 periode terakhir). Pilih jenis angka di filter kanan atas.';
    }

    /**
     * @return array{
     *     labels: list<string>,
     *     series: array<string, list<int|float>>,
     *     period_count: int,
     * }
     */
    protected function series(): array
    {
        return app(MonitoringOverviewService::class)->metricSeries(
            $this->resolvedDistrictId(),
            6,
        );
    }

    protected function getData(): array
    {
        $series = $this->series();

        if ($series['period_count'] < 1) {
            return [
                'datasets' => [
                    [
                        'label' => 'Belum ada data',
                        'data' => [],
                        'borderColor' => '#9ca3af',
                        'backgroundColor' => 'rgba(156, 163, 175, 0.15)',
                    ],
                ],
                'labels' => [],
            ];
        }

        $filter = array_key_exists((string) $this->filter, $this->getFilters() ?? [])
            ? (string) $this->filter
            : 'members';

        $labels = match ($filter) {
            'business_volume' => 'Volume usaha',
            'assets' => 'Aset',
            'capital' => 'Modal sendiri',
            default => 'Anggota',
        };

        $color = match ($filter) {
            'business_volume' => '#22c55e',
            'assets' => '#3b82f6',
            'capital' => '#8b5cf6',
            default => '#ef4444',
        };

        return [
            'datasets' => [
                [
                    'label' => $labels,
                    'data' => $series['series'][$filter] ?? [],
                    'borderColor' => $color,
                    'backgroundColor' => $color.'33',
                    'fill' => 'start',
                    'tension' => 0.3,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    protected function getOptions(): array
    {
        $empty = $this->series()['period_count'] < 1;

        return [
            'plugins' => [
                'legend' => [
                    'display' => ! $empty,
                    'position' => 'bottom',
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'display' => ! $empty,
                ],
                'x' => [
                    'display' => ! $empty,
                ],
            ],
        ];
    }
}
