<?php

namespace App\Filament\Resources\CourierWallets;

use App\Filament\Resources\CourierWallets\Pages\CreateCourierWallet;
use App\Filament\Resources\CourierWallets\Pages\EditCourierWallet;
use App\Filament\Resources\CourierWallets\Pages\ListCourierWallets;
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

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Wallet Kurir';

    protected static ?string $pluralModelLabel = 'wallet kurir';

    protected static string | UnitEnum | null $navigationGroup = 'Kurir';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah total wallet kurir';
    }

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
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourierWallets::route('/'),
            // Disable create/edit - wallet auto-created
            // 'create' => CreateCourierWallet::route('/create'),
            // 'edit' => EditCourierWallet::route('/{record}/edit'),
        ];
    }
}
