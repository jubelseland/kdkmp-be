<?php

namespace App\Filament\Superadmin\Widgets;

use App\Support\CooperativeActivityRanking;
use Illuminate\Support\Collection;

class TopLoanCooperativesChart extends TopCooperativesMetricChart
{
    protected ?string $heading = 'Top 10 Pinjaman';

    protected static ?int $sort = 3;

    protected function ranking(CooperativeActivityRanking $ranking): Collection
    {
        return $ranking->topByLoanPortfolio($this->cooperativeType, $this->resolveDistrictId());
    }

    protected function datasetLabel(): string
    {
        return 'Piutang pinjaman';
    }

    protected function chartColor(): string
    {
        return '#d97706';
    }
}
