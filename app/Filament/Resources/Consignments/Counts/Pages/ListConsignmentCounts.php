<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Counts\Pages;

use App\Filament\Resources\Consignments\Actions\CountGoodsAction;
use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentCounts extends ListRecords
{
    protected static string $resource = ConsignmentCountResource::class;

    protected function getHeaderActions(): array
    {
        return [CountGoodsAction::make()];
    }
}
