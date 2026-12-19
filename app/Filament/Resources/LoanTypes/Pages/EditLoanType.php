<?php

namespace App\Filament\Resources\LoanTypes\Pages;

use App\Filament\Resources\LoanTypes\LoanTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLoanType extends EditRecord
{
    protected static string $resource = LoanTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
            ForceDeleteAction::make()->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
            RestoreAction::make(),
        ];
    }
}
