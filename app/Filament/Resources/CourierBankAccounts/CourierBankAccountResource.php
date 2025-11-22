<?php

namespace App\Filament\Resources\CourierBankAccounts;

use App\Filament\Resources\CourierBankAccounts\Pages\CreateCourierBankAccount;
use App\Filament\Resources\CourierBankAccounts\Pages\EditCourierBankAccount;
use App\Filament\Resources\CourierBankAccounts\Pages\ListCourierBankAccounts;
use App\Filament\Resources\CourierBankAccounts\Schemas\CourierBankAccountForm;
use App\Filament\Resources\CourierBankAccounts\Tables\CourierBankAccountsTable;
use App\Models\CourierBankAccount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CourierBankAccountResource extends Resource
{
    protected static ?string $model = CourierBankAccount::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $recordTitleAttribute = 'account_number';

    protected static ?string $navigationLabel = 'Rekening Bank Kurir';

    protected static ?string $pluralModelLabel = 'rekening bank kurir';

    protected static string | UnitEnum | null $navigationGroup = 'Kurir';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count() ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return CourierBankAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourierBankAccountsTable::configure($table);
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
            'index' => ListCourierBankAccounts::route('/'),
            'create' => CreateCourierBankAccount::route('/create'),
            'edit' => EditCourierBankAccount::route('/{record}/edit'),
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
