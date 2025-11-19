<?php

namespace App\Filament\Resources\ProgramAccounts;

use App\Filament\Resources\ProgramAccounts\Pages\CreateProgramAccount;
use App\Filament\Resources\ProgramAccounts\Pages\EditProgramAccount;
use App\Filament\Resources\ProgramAccounts\Pages\ListProgramAccounts;
use App\Filament\Resources\ProgramAccounts\Pages\ViewProgramAccount;
use App\Filament\Resources\ProgramAccounts\RelationManagers\ObligationsRelationManager;
use App\Filament\Resources\ProgramAccounts\RelationManagers\TransactionsRelationManager;
use App\Filament\Resources\ProgramAccounts\Schemas\ProgramAccountForm;
use App\Filament\Resources\ProgramAccounts\Tables\ProgramAccountsTable;
use App\Models\ProgramAccount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProgramAccountResource extends Resource
{
    protected static ?string $model = ProgramAccount::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $recordTitleAttribute = 'account_number';

    protected static ?string $navigationLabel = 'Rekening Tabungan';

    protected static ?string $pluralModelLabel = 'Rekening Tabungan';

    protected static string | UnitEnum | null $navigationGroup = 'Program Tabungan';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah total rekening tabungan';
    }

    public static function form(Schema $schema): Schema
    {
        return ProgramAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProgramAccountsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ObligationsRelationManager::class,
            TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProgramAccounts::route('/'),
            'create' => CreateProgramAccount::route('/create'),
            'view' => ViewProgramAccount::route('/{record}'),
            'edit' => EditProgramAccount::route('/{record}/edit'),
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
