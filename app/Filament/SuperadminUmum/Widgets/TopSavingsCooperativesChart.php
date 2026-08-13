<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\TopSavingsCooperativesChart as BaseTopSavingsCooperativesChart;

class TopSavingsCooperativesChart extends BaseTopSavingsCooperativesChart
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
