<?php

namespace App\Filament\Resources\ShuAllocationTypes\Pages;

use App\Filament\Resources\ShuAllocationTypes\ShuAllocationTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShuAllocationTypes extends ManageRecords
{
    protected static string $resource = ShuAllocationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Tipe Alokasi SHU')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Tipe Alokasi SHU'),
        ];
    }
}
