<?php

namespace App\Filament\Resources\ShuPeriods\Pages;

use App\Filament\Resources\ShuPeriods\ShuPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListShuPeriods extends ListRecords
{
    protected static string $resource = ShuPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Periode SHU')
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
