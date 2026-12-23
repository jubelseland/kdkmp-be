<?php

namespace App\Filament\Resources\LoanPayments\Pages;

use App\Filament\Resources\LoanPayments\LoanPaymentResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLoanPayment extends EditRecord
{
    protected static string $resource = LoanPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
            ForceDeleteAction::make()->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
            RestoreAction::make(),
        ];
    }
}
