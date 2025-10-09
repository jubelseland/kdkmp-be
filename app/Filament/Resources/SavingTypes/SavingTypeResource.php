<?php

namespace App\Filament\Resources\SavingTypes;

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
    protected static ?string $model = SavingType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $pluralModelLabel = 'Jenis Simpanan';

    protected static ?string $navigationLabel = 'Jenis Simpanan';

    protected static string | UnitEnum | null $navigationGroup = 'Simpanan';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah total jenis simpanan';
    }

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
