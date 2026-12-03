<?php

namespace App\Filament\Resources\ShuAllocationSettings;

use App\Filament\Concerns\InSettingsCluster;
use App\Filament\Resources\ShuAllocationSettings\Pages\CreateShuAllocationSetting;
use App\Filament\Resources\ShuAllocationSettings\Pages\EditShuAllocationSetting;
use App\Filament\Resources\ShuAllocationSettings\Pages\ListShuAllocationSettings;
use App\Filament\Resources\ShuAllocationSettings\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\ShuAllocationSettings\Schemas\ShuAllocationSettingForm;
use App\Filament\Resources\ShuAllocationSettings\Tables\ShuAllocationSettingsTable;
use App\Models\ShuAllocationSetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ShuAllocationSettingResource extends Resource
{
    use InSettingsCluster;

    protected static ?string $model = ShuAllocationSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Pengaturan Alokasi SHU';

    protected static ?string $pluralModelLabel = 'Pengaturan Alokasi SHU';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return ShuAllocationSettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShuAllocationSettingsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShuAllocationSettings::route('/'),
            'create' => CreateShuAllocationSetting::route('/create'),
            'edit' => EditShuAllocationSetting::route('/{record}/edit'),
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
