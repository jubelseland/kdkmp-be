<?php

namespace App\Filament\Resources\ProgramTransactions\Pages;

use App\Filament\Resources\ProgramTransactions\ProgramTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListProgramTransactions extends ListRecords
{
    protected static string $resource = ProgramTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
