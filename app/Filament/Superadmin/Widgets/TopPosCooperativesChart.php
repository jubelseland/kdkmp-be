<?php

namespace App\Filament\Superadmin\Widgets;

use App\Support\CooperativeActivityRanking;
use Illuminate\Support\Collection;

class TopPosCooperativesChart extends TopCooperativesMetricChart
{
    protected ?string $heading = 'Top 10 Omset POS';

    protected static ?int $sort = 4;

    protected function ranking(CooperativeActivityRanking $ranking): Collection
    {
        return $ranking->topByPosRevenue($this->cooperativeType, $this->resolveDistrictId());
    }

    protected function datasetLabel(): string
    {
        return 'Omset POS';
    }

    protected function chartColor(): string
    {
        return '#0891b2';
    }
}
