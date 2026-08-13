<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\Actions\BackfillSavingAccountsAction;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditSavingType extends EditRecord
{
    protected static string $resource = SavingTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            BackfillSavingAccountsAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
