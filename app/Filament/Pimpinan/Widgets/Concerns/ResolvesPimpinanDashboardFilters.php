<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets\Concerns;

use App\Models\ReportingPeriod;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Support\Pimpinan\PimpinanRequestMemo;

trait ResolvesPimpinanDashboardFilters
{
    protected function dashboardDistrictId(): ?int
    {
        $districtId = $this->pageFilters['district_id'] ?? null;

        return filled($districtId) ? (int) $districtId : null;
    }

    protected function dashboardPeriod(): ?ReportingPeriod
    {
        $periodId = $this->pageFilters['reporting_period_id'] ?? null;

        if (! filled($periodId)) {
            return null;
        }

        $periodId = (int) $periodId;

        return PimpinanRequestMemo::remember(
            "reporting-period:{$periodId}",
            fn (): ?ReportingPeriod => ReportingPeriod::query()->find($periodId),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function dashboardSummary(): array
    {
        $districtId = $this->dashboardDistrictId();
        $period = $this->dashboardPeriod();
        $key = 'kdkmp-summary:'.($districtId ?? 'all').':'.($period?->id ?? 'live');

        return PimpinanRequestMemo::remember(
            $key,
            fn (): array => app(KdkmpOverviewService::class)->summary($districtId, $period),
        );
    }
}
