<?php

namespace App\Filament\Resources\SavingTypes;

use App\Filament\Concerns\InSettingsCluster;
use App\Filament\Resources\SavingTypes\Pages\CreateSavingType;
use App\Filament\Resources\SavingTypes\Pages\EditSavingType;
use App\Filament\Resources\SavingTypes\Pages\ListSavingTypes;
use App\Filament\Resources\SavingTypes\Schemas\SavingTypeForm;
use App\Filament\Resources\SavingTypes\Tables\SavingTypesTable;
use App\Models\SavingType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SavingTypeResource extends Resource
{
    use InSettingsCluster;

    protected static ?string $model = SavingType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $pluralModelLabel = 'Data Jenis Simpanan';

    protected static ?string $navigationLabel = 'Data Jenis Simpanan';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return SavingTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingTypesTable::configure($table);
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
            'index' => ListSavingTypes::route('/'),
            'create' => CreateSavingType::route('/create'),
            'edit' => EditSavingType::route('/{record}/edit'),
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
