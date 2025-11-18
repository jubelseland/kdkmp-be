<?php

namespace App\Filament\Resources\PosTransactions;

use App\Filament\Resources\PosTransactions\RelationManagers\TransactionDetailsRelationManager;
use App\Filament\Resources\PosTransactions\Pages\CreatePosTransaction;
use App\Filament\Resources\PosTransactions\Pages\EditPosTransaction;
use App\Filament\Resources\PosTransactions\Pages\ListPosTransactions;
use App\Filament\Resources\PosTransactions\Schemas\PosTransactionForm;
use App\Filament\Resources\PosTransactions\Tables\PosTransactionsTable;
use App\Models\PosTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class PosTransactionResource extends Resource
{
    protected static ?string $model = PosTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string | UnitEnum | null $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'Laporan Transaksi';

    protected static ?string $pluralModelLabel = 'Laporan Transaksi';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return PosTransactionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PosTransactionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            TransactionDetailsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosTransactions::route('/'),
            'create' => CreatePosTransaction::route('/create'),
            'view' => \App\Filament\Resources\PosTransactions\Pages\ViewPosTransaction::route('/{record}'),
            'edit' => EditPosTransaction::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
