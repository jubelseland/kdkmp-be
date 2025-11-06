<?php

namespace App\Filament\Resources\ExpenseReports\Pages;

use App\Filament\Resources\ExpenseReports\ExpenseReportResource;
use Filament\Resources\Pages\ListRecords;

class ListExpenseReports extends ListRecords
{
    protected static string $resource = ExpenseReportResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}

