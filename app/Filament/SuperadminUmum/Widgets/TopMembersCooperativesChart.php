<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\TopMembersCooperativesChart as BaseTopMembersCooperativesChart;

class TopMembersCooperativesChart extends BaseTopMembersCooperativesChart
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;

    protected function chartColor(): string
    {
        return '#7c3aed';
    }
}
