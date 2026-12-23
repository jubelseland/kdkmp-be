<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\Actions\InterestTaxSettingAction;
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
            InterestTaxSettingAction::make(),
            CreateAction::make()
                ->label('Tambah Jenis Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->url(fn (): string => SavingTypeResource::getUrl('create')),
        ];
    }
}
