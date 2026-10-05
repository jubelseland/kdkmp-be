<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Services\Pimpinan\LaporanRingkasService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class PimpinanLaporanPriorities extends Widget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.laporan-priorities';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $report = app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        );

        return [
            'priorities' => $report['priorities'],
        ];
    }
}
