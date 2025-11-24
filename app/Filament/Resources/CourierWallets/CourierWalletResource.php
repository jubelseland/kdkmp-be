<?php

namespace App\Filament\Resources\CourierWallets;

use App\Filament\Resources\CourierWallets\Pages\ListCourierWallets;
use App\Filament\Resources\CourierWallets\Pages\ViewCourierWallet;
use App\Filament\Resources\CourierWallets\RelationManagers\TransactionsRelationManager;
use App\Filament\Resources\CourierWallets\Schemas\CourierWalletForm;
use App\Filament\Resources\CourierWallets\Tables\CourierWalletsTable;
use App\Models\CourierWallet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class CourierWalletResource extends Resource
{
    protected static ?string $model = CourierWallet::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Dompet Kurir';

    protected static ?string $pluralModelLabel = 'dompet kurir';

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Kurir';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return CourierWalletForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourierWalletsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourierWallets::route('/'),
            'view' => ViewCourierWallet::route('/{record}'),
        ];
    }
}
