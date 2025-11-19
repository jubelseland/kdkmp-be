<?php

namespace App\Filament\Resources\ProgramAccounts\Pages;

use App\Filament\Resources\ProgramAccounts\ProgramAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProgramAccounts extends ListRecords
{
    protected static string $resource = ProgramAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
