<?php

namespace App\Filament\Superadmin\Widgets;

use App\Support\CooperativeActivityRanking;
use Illuminate\Support\Collection;

class TopMembersCooperativesChart extends TopCooperativesMetricChart
{
    protected ?string $heading = 'Top 10 Anggota Aktif';

    protected static ?int $sort = 1;

    protected function ranking(CooperativeActivityRanking $ranking): Collection
    {
        return $ranking->topByActiveMembers($this->cooperativeType, $this->resolveDistrictId());
    }

    protected function datasetLabel(): string
    {
        return 'Anggota aktif';
    }

    protected function chartColor(): string
    {
        return '#16a34a';
    }
}
