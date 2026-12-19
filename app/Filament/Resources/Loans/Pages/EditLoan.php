<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLoan extends EditRecord
{
    protected static string $resource = LoanResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Selama masih pending, jumlah yang diedit admin adalah jumlah ajuan yang baru (bukan koreksi persetujuan).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->getRecord()->status === 'pending' && isset($data['amount'])) {
            $data['requested_amount'] = $data['amount'];
        }

        return $data;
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
