<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\PlatformStatsOverview as BasePlatformStatsOverview;

class PlatformStatsOverview extends BasePlatformStatsOverview
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
