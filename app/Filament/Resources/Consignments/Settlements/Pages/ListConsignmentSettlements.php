<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Settlements\Pages;

use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentSettlements extends ListRecords
{
    use OrdersKonsinyasiMenu;

    protected static string $resource = ConsignmentSettlementResource::class;
}
