<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Counts\Pages;

use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentCounts extends ListRecords
{
    use OrdersKonsinyasiMenu;

    protected static string $resource = ConsignmentCountResource::class;
}
