<?php

namespace App\Filament\Resources\ExpenseReports;

use App\Filament\Resources\ExpenseReports\Pages\ListExpenseReports;
use App\Filament\Resources\ExpenseReports\Tables\ExpenseReportsTable;
use App\Models\CashLedger;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

class ExpenseReportResource extends Resource
{
    protected static ?string $model = CashLedger::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-down';

    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?string $navigationLabel = 'Pengeluaran';

    protected static ?string $pluralModelLabel = 'Pengeluaran';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return ExpenseReportsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenseReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()
            ->where('outflow', '>', 0)
            ->where('status', 'posted');
    }
}

