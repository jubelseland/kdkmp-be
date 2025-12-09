<?php

namespace App\Filament\Resources\DeliverySettings;

use App\Filament\Resources\DeliverySettings\Pages\CreateDeliverySetting;
use App\Filament\Resources\DeliverySettings\Pages\EditDeliverySetting;
use App\Filament\Resources\DeliverySettings\Pages\ListDeliverySettings;
use App\Filament\Resources\DeliverySettings\Schemas\DeliverySettingForm;
use App\Filament\Resources\DeliverySettings\Tables\DeliverySettingsTable;
use App\Models\DeliverySetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class DeliverySettingResource extends Resource
{
    protected static ?string $model = DeliverySetting::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $recordTitleAttribute = 'cooperative.name';

    protected static ?string $modelLabel = 'Pengaturan Ongkir';

    protected static ?string $navigationLabel = 'Pengaturan Ongkir';

    protected static ?string $pluralModelLabel = 'Pengaturan Ongkir';

    protected static string | UnitEnum | null $navigationGroup = 'Marketplace';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return DeliverySettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DeliverySettingsTable::configure($table);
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
            'index' => ListDeliverySettings::route('/'),
            // 'create' => CreateDeliverySetting::route('/create'),
            // 'edit' => EditDeliverySetting::route('/{record}/edit'),
        ];
    }
}
