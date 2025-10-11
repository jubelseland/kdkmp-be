<?php

namespace App\Filament\Resources\SavingWithdrawals\Pages;

use App\Filament\Resources\SavingWithdrawals\SavingWithdrawalResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditSavingWithdrawal extends EditRecord
{
    protected static string $resource = SavingWithdrawalResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
