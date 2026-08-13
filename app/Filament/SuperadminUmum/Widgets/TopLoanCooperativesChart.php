<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\TopLoanCooperativesChart as BaseTopLoanCooperativesChart;

class TopLoanCooperativesChart extends BaseTopLoanCooperativesChart
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
