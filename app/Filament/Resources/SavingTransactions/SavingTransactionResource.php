<?php

namespace App\Filament\Resources\SavingTransactions;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\SavingTransactions\Pages\CreateSavingTransaction;
use App\Filament\Resources\SavingTransactions\Pages\EditSavingTransaction;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm;
use App\Filament\Resources\SavingTransactions\Tables\SavingTransactionsTable;
use App\Models\SavingTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SavingTransactionResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = SavingTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Transaksi Simpanan';

    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?string $pluralModelLabel = 'Transaksi Simpanan';

    protected static string|UnitEnum|null $navigationGroup = 'Simpanan';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('confirmation_status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Transaksi menunggu konfirmasi';
    }

    public static function form(Schema $schema): Schema
    {
        return SavingTransactionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingTransactionsTable::configure($table);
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
            'index' => ListSavingTransactions::route('/'),
            'create' => CreateSavingTransaction::route('/create'),
            // 'edit' => EditSavingTransaction::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['savingAccount.member', 'savingAccount.savingType', 'paymentMethod', 'processedBy']);
    }
}
