<?php

namespace App\Filament\Superadmin\Widgets;

use App\Support\CooperativeActivityRanking;
use Illuminate\Support\Collection;

class TopSavingsCooperativesChart extends TopCooperativesMetricChart
{
    protected ?string $heading = 'Top 10 Simpanan';

    protected static ?int $sort = 2;

    protected function ranking(CooperativeActivityRanking $ranking): Collection
    {
        return $ranking->topBySavingsBalance($this->cooperativeType, $this->resolveDistrictId());
    }

    protected function datasetLabel(): string
    {
        return 'Saldo simpanan';
    }

    protected function chartColor(): string
    {
        return '#2563eb';
    }
}
