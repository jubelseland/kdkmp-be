<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditSavingAccount extends EditRecord
{
    protected static string $resource = SavingAccountResource::class;

    public function getTitle(): string
    {
        $memberName = $this->record->member->full_name ?? 'Anggota';
        $savingType = $this->record->savingType->name ?? 'Simpanan';
        $accountNumber = $this->record->account_number ?? '';

        return "{$savingType} - {$memberName} ({$accountNumber})";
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
