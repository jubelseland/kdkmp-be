<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Receipts\Pages;

use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentReceipts extends ListRecords
{
    use OrdersKonsinyasiMenu;

    protected static string $resource = ConsignmentReceiptResource::class;
}
