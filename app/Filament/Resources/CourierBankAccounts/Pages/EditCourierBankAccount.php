<?php

namespace App\Filament\Resources\CourierBankAccounts\Pages;

use App\Filament\Resources\CourierBankAccounts\CourierBankAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditCourierBankAccount extends EditRecord
{
    protected static string $resource = CourierBankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
