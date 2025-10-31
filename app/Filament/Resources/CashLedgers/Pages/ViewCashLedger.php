<?php

namespace App\Filament\Resources\CashLedgers\Pages;

use App\Filament\Resources\CashLedgers\CashLedgerResource;
use Filament\Resources\Pages\ViewRecord;

class ViewCashLedger extends ViewRecord
{
    protected static string $resource = CashLedgerResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
