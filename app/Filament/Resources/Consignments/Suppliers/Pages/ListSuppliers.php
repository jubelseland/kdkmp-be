<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Suppliers\Pages;

use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSuppliers extends ListRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SupplierResource::saveAction('createSupplier')
                ->label('Tambah supplier')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah supplier'),
        ];
    }
}
