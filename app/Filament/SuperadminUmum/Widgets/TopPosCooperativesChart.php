<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\TopPosCooperativesChart as BaseTopPosCooperativesChart;

class TopPosCooperativesChart extends BaseTopPosCooperativesChart
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
