<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets\Concerns;

use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Filter halaman KKPKK (periode, kecamatan, koperasi, indikator, kategori) untuk widget.
 */
trait ResolvesKkpkkFilters
{
    use InteractsWithPageFilters;

    protected function kkpkkPeriod(): ?ReportingPeriod
    {
        $periodId = $this->pageFilters['reporting_period_id'] ?? null;

        if (blank($periodId)) {
            return null;
        }

        $periodId = (int) $periodId;

        return PimpinanRequestMemo::remember(
            "reporting-period:{$periodId}",
            fn (): ?ReportingPeriod => ReportingPeriod::query()->find($periodId),
        );
    }

    protected function kkpkkDistrictId(): ?int
    {
        $districtId = $this->pageFilters['district_id'] ?? null;

        return filled($districtId) ? (int) $districtId : null;
    }

    protected function kkpkkCooperativeId(): ?int
    {
        $cooperativeId = $this->pageFilters['cooperative_id'] ?? null;

        return filled($cooperativeId) ? (int) $cooperativeId : null;
    }

    protected function kkpkkIndicator(): ?PerformanceIndicator
    {
        return PerformanceIndicator::tryFrom((string) ($this->pageFilters['indicator'] ?? ''));
    }

    protected function kkpkkCategory(): ?HealthCategory
    {
        return HealthCategory::tryFrom((string) ($this->pageFilters['category'] ?? ''));
    }

    /**
     * @return array{0: ?ReportingPeriod, 1: ?int, 2: ?int, 3: ?PerformanceIndicator}
     */
    protected function kkpkkScope(): array
    {
        return [
            $this->kkpkkPeriod(),
            $this->kkpkkDistrictId(),
            $this->kkpkkCooperativeId(),
            $this->kkpkkIndicator(),
        ];
    }
}
