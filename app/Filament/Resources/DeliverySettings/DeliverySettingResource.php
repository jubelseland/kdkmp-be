<?php

namespace App\Filament\Resources\DeliverySettings;

use App\Filament\Concerns\InSettingsCluster;
use App\Filament\Resources\DeliverySettings\Pages\ManageDeliverySetting;
use App\Filament\Resources\DeliverySettings\Schemas\DeliverySettingForm;
use App\Models\DeliverySetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class DeliverySettingResource extends Resource
{
    use InSettingsCluster;

    protected static ?string $model = DeliverySetting::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $recordTitleAttribute = 'cooperative.name';

    protected static ?string $modelLabel = 'Pengaturan Ongkir';

    protected static ?string $navigationLabel = 'Pengaturan Ongkir';

    protected static ?string $pluralModelLabel = 'Pengaturan Ongkir';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return DeliverySettingForm::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDeliverySetting::route('/'),
        ];
    }
}
