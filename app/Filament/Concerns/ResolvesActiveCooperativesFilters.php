<?php

namespace App\Filament\Concerns;

trait ResolvesActiveCooperativesFilters
{
    protected function resolveDistrictId(): ?int
    {
        $districtId = $this->pageFilters['district_id'] ?? null;

        if ($districtId === null || $districtId === '') {
            return null;
        }

        return (int) $districtId;
    }
}
