<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Returns\Pages;

use App\Filament\Resources\Consignments\Actions\ReturnGoodsAction;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentReturns extends ListRecords
{
    protected static string $resource = ConsignmentReturnResource::class;

    protected function getHeaderActions(): array
    {
        return [ReturnGoodsAction::make()];
    }
}
