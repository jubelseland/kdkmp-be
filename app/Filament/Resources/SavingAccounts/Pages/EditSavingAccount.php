<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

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

    public function getBreadcrumb(): string
    {
        return 'Detail';
    }

    /** Rekening tidak punya kolom yang bisa diubah. */
    protected function getFormActions(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                DeleteAction::make()
                    ->visible(fn (Model $record): bool => ! $record->isDeletionLocked()),
                ForceDeleteAction::make()
                    ->visible(fn (Model $record): bool => ! $record->isDeletionLocked(true)),
                RestoreAction::make(),
            ])->label('Lainnya')->button()->color('gray'),
        ];
    }
}
