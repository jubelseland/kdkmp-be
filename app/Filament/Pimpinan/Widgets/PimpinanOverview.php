<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Services\Pimpinan\DistrictConditionReportService;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Tabel sebaran kondisi per kecamatan (bawah Ringkasan).
 */
class PimpinanOverview extends Widget
{
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.overview';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $districtId = $this->dashboardDistrictId();
        $period = $this->dashboardPeriod();

        $districtConditionRows = app(DistrictConditionReportService::class)
            ->rows($period, $districtId)
            ->map(function (array $row): array {
                return [
                    ...$row,
                    'url' => $row['district_id'] !== null
                        ? CooperativeDrilldownUrl::district($row['district_id'])
                        : CooperativeDrilldownUrl::all(),
                ];
            });

        return [
            'districtConditionRows' => $districtConditionRows,
            'cooperativeIndexUrl' => CooperativeDrilldownUrl::all($districtId),
        ];
    }
}
