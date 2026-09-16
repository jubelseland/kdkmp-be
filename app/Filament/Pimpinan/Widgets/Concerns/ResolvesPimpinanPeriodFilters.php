<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets\Concerns;

use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Livewire\Attributes\Reactive;

trait ResolvesPimpinanPeriodFilters
{
    #[Reactive]
    public ?int $reportingPeriodId = null;

    #[Reactive]
    public ?int $districtId = null;

    protected function resolvedPeriod(): ?ReportingPeriod
    {
        $periodId = $this->reportingPeriodId;

        if (
            property_exists($this, 'pageFilters')
            && is_array($this->pageFilters)
            && filled($this->pageFilters['reporting_period_id'] ?? null)
        ) {
            $periodId = (int) $this->pageFilters['reporting_period_id'];
        }

        if ($periodId === null) {
            return null;
        }

        $periodId = (int) $periodId;

        return PimpinanRequestMemo::remember(
            "reporting-period:{$periodId}",
            fn (): ?ReportingPeriod => ReportingPeriod::query()->find($periodId),
        );
    }

    protected function resolvedDistrictId(): ?int
    {
        if (
            property_exists($this, 'pageFilters')
            && is_array($this->pageFilters)
            && filled($this->pageFilters['district_id'] ?? null)
        ) {
            return (int) $this->pageFilters['district_id'];
        }

        return $this->districtId;
    }
}
