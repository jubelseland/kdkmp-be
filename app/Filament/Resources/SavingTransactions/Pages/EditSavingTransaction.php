<?php

namespace App\Filament\Resources\SavingTransactions\Pages;

use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSavingTransaction extends EditRecord
{
    protected static string $resource = SavingTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
            ForceDeleteAction::make()
                ->visible(fn (Model $record): bool => ! $record->isDeletionLocked(true)),
            RestoreAction::make(),
        ];
    }
}
