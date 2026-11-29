<?php

namespace App\Filament\Resources\ShuDistributions\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\ShuDistributions\ShuDistributionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateShuDistribution extends CreateRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = ShuDistributionResource::class;
}
