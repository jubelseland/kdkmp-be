<?php

namespace App\Filament\Superadmin\Widgets;

use App\Support\CooperativeActivityRanking;
use Illuminate\Support\Collection;

class TopMarketplaceCooperativesChart extends TopCooperativesMetricChart
{
    protected ?string $heading = 'Top 10 Omset Marketplace';

    protected static ?int $sort = 5;

    protected function ranking(CooperativeActivityRanking $ranking): Collection
    {
        return $ranking->topByMarketplaceRevenue($this->cooperativeType, $this->resolveDistrictId());
    }

    protected function datasetLabel(): string
    {
        return 'Omset marketplace';
    }

    protected function chartColor(): string
    {
        return '#7c3aed';
    }
}
