<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListShuAllocationSettings extends ListRecords
{
    protected static string $resource = ShuAllocationSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
