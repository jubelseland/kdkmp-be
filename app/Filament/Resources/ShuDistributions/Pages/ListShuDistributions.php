<?php

namespace App\Filament\Resources\ShuDistributions\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\ShuDistributions\ShuDistributionResource;
use Filament\Resources\Pages\ListRecords;

class ListShuDistributions extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = ShuDistributionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Disable create - distributions dibuat otomatis dari action "Bagikan SHU"
        ];
    }
}
