<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\SavingTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSavingTypes extends ListRecords
{
    protected static string $resource = SavingTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jenis Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Jenis Simpanan'),
        ];
    }
}
