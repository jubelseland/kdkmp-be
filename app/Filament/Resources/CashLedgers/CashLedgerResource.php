<?php

namespace App\Filament\Resources\CashLedgers;

use App\Filament\Resources\CashLedgers\Pages\ListCashLedgers;
use App\Filament\Resources\CashLedgers\Pages\ViewCashLedger;
use App\Filament\Resources\CashLedgers\Schemas\CashLedgerForm;
use App\Filament\Resources\CashLedgers\Schemas\CashLedgerInfolist;
use App\Filament\Resources\CashLedgers\Tables\CashLedgersTable;
use App\Models\CashLedger;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class CashLedgerResource extends Resource
{
    protected static ?string $model = CashLedger::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?string $navigationLabel = 'Buku Besar';

    protected static ?string $pluralModelLabel = 'Buku Besar';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return CashLedgerForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CashLedgerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CashLedgersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashLedgers::route('/'),
            'view' => ViewCashLedger::route('/{record}'),
        ];
    }
}
