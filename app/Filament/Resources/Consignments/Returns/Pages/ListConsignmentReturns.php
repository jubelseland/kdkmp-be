<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Returns\Pages;

use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentReturns extends ListRecords
{
    use OrdersKonsinyasiMenu;

    protected static string $resource = ConsignmentReturnResource::class;
}
