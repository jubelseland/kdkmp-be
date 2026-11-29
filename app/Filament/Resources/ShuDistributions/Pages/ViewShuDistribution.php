<?php

namespace App\Filament\Resources\ShuDistributions\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\ShuDistributions\ShuDistributionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewShuDistribution extends ViewRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = ShuDistributionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // EditAction::make(),
        ];
    }

    public function getTitle(): string
    {
        return 'Detail Pembagian SHU';
    }
}
