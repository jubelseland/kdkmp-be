<?php

namespace App\Filament\Resources\ProgramAccounts\Pages;

use App\Filament\Resources\ProgramAccounts\ProgramAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditProgramAccount extends EditRecord
{
    protected static string $resource = ProgramAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
