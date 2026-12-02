<?php

namespace App\Filament\Resources\ChartOfAccounts\Pages;

use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Models\ChartOfAccount;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditChartOfAccount extends EditRecord
{
    protected static string $resource = ChartOfAccountResource::class;

    protected function getHeaderActions(): array
    {
        // Aturan dari penghapusan massal lama: akun global, terkunci (punya transaksi), atau
        // punya sub-akun tidak boleh dihapus.
        return [
            DeleteAction::make()
                ->visible(fn (ChartOfAccount $record): bool => $this->canRemove($record))
                ->modalDescription('Akun yang sudah dihapus dapat dipulihkan.'),
            ForceDeleteAction::make()
                ->visible(fn (ChartOfAccount $record): bool => $this->canRemove($record)),
            RestoreAction::make(),
        ];
    }

    private function canRemove(ChartOfAccount $record): bool
    {
        if (Filament::getTenant() && $record->isGlobal()) {
            return false;
        }

        return $record->canBeDeleted();
    }
}
