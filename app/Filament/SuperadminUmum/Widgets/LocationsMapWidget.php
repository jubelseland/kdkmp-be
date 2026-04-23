<?php

namespace App\Filament\SuperadminUmum\Widgets;

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\LocationsMapWidget as BaseLocationsMapWidget;

class LocationsMapWidget extends BaseLocationsMapWidget
{
    protected ?CooperativeType $cooperativeType = CooperativeType::Umum;
}
