<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Services\Pimpinan\LaporanRingkasService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class PimpinanLaporanTrendStats extends Widget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.laporan-trend-stats';

    /**
     * @return array<string, mixed>
     */
    protected function trends(): array
    {
        return app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        )['trends'];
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
            'previous_missing' => 'Data triwulan sebelumnya belum direkam. Perlu dua periode berurutan agar tren muncul.',
            'no_previous' => 'Belum ada triwulan sebelumnya untuk dibandingkan.',
            default => 'Tren belum tersedia. Perlu rekaman data dua triwulan berurutan.',
        };

        return [
            'available' => $available,
            'emptyMessage' => $emptyMessage,
            'metrics' => $trends['metrics'] ?? [],
        ];
    }
}
