<?php

namespace App\Filament\Resources\SavingObligations;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\SavingObligations\Pages\CreateSavingObligation;
use App\Filament\Resources\SavingObligations\Pages\EditSavingObligation;
use App\Filament\Resources\SavingObligations\Pages\ListSavingObligations;
use App\Filament\Resources\SavingObligations\Schemas\SavingObligationForm;
use App\Filament\Resources\SavingObligations\Tables\SavingObligationsTable;
use App\Models\SavingObligation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SavingObligationResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = SavingObligation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Simpanan Wajib & Pokok';

    protected static ?string $modelLabel = 'Simpanan Wajib & Pokok';

    protected static ?string $pluralModelLabel = 'Simpanan Wajib & Pokok';

    protected static string|UnitEnum|null $navigationGroup = 'Simpanan';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Simpanan wajib yang belum dibayar';
    }

    public static function form(Schema $schema): Schema
    {
        return SavingObligationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingObligationsTable::configure($table);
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
            'index' => ListSavingObligations::route('/'),
            'create' => CreateSavingObligation::route('/create'),
            'edit' => EditSavingObligation::route('/{record}/edit'),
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
