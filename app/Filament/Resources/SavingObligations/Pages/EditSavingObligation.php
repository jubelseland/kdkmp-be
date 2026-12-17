<?php

namespace App\Filament\Resources\SavingObligations\Pages;

use App\Filament\Resources\SavingObligations\SavingObligationResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSavingObligation extends EditRecord
{
    protected static string $resource = SavingObligationResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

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
