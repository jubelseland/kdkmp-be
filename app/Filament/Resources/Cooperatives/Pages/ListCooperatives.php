<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCooperatives extends ListRecords
{
    protected static string $resource = CooperativeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Koperasi')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Koperasi'),
        ];
    }
}
