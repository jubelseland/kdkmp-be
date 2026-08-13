<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\TopMarketplaceCooperativesChart as BaseTopMarketplaceCooperativesChart;

class TopMarketplaceCooperativesChart extends BaseTopMarketplaceCooperativesChart
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
