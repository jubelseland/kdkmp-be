<?php

namespace App\Filament\Resources\SavingAccounts;

use App\Filament\Resources\SavingAccounts\Pages\CreateSavingAccount;
use App\Filament\Resources\SavingAccounts\Pages\EditSavingAccount;
use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Filament\Resources\SavingAccounts\Schemas\SavingAccountForm;
use App\Filament\Resources\SavingAccounts\Tables\SavingAccountsTable;
use App\Filament\Resources\SavingAccounts\RelationManagers\SavingTransactionsRelationManager;
use App\Models\SavingAccount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SavingAccountResource extends Resource
{
    protected static ?string $model = SavingAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'account_number';

    protected static ?string $pluralModelLabel = 'rekening simpanan';

    protected static ?string $navigationLabel = 'Rekening Simpanan';

    protected static string | UnitEnum | null $navigationGroup = 'Simpanan';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah total rekening simpanan';
    }

    public static function form(Schema $schema): Schema
    {
        return SavingAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingAccountsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            SavingTransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSavingAccounts::route('/'),
            // 'create' => CreateSavingAccount::route('/create'),
            'edit' => EditSavingAccount::route('/{record}/edit'),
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
