<?php

namespace App\Filament\Resources\CashLedgers\Pages;

use App\Filament\Resources\CashLedgers\CashLedgerResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCashLedger extends EditRecord
{
    protected static string $resource = CashLedgerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
