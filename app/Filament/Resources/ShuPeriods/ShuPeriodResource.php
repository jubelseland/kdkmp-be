<?php

namespace App\Filament\Resources\ShuPeriods;

use App\Filament\Resources\ShuPeriods\Pages\CreateShuPeriod;
use App\Filament\Resources\ShuPeriods\Pages\EditShuPeriod;
use App\Filament\Resources\ShuPeriods\Pages\ListShuPeriods;
use App\Filament\Resources\ShuPeriods\Schemas\ShuPeriodForm;
use App\Filament\Resources\ShuPeriods\Tables\ShuPeriodsTable;
use App\Models\ShuPeriod;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ShuPeriodResource extends Resource
{
    protected static bool $isScopedToTenant = true;

    protected static ?string $model = ShuPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Data Periode SHU';

    protected static ?string $pluralModelLabel = 'Data Periode SHU';

    protected static string|UnitEnum|null $navigationGroup = 'Sisa Hasil Usaha';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'period_year';

    public static function form(Schema $schema): Schema
    {
        return ShuPeriodForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShuPeriodsTable::configure($table);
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
            'index' => ListShuPeriods::route('/'),
            'create' => CreateShuPeriod::route('/create'),
            'edit' => EditShuPeriod::route('/{record}/edit'),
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
