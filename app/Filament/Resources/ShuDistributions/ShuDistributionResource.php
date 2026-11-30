<?php

namespace App\Filament\Resources\ShuDistributions;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\ShuDistributions\Pages\CreateShuDistribution;
use App\Filament\Resources\ShuDistributions\Pages\EditShuDistribution;
use App\Filament\Resources\ShuDistributions\Pages\ListShuDistributions;
use App\Filament\Resources\ShuDistributions\Pages\ViewShuDistribution;
use App\Filament\Resources\ShuDistributions\Schemas\ShuDistributionForm;
use App\Filament\Resources\ShuDistributions\Schemas\ShuDistributionInfolist;
use App\Filament\Resources\ShuDistributions\Tables\ShuDistributionsTable;
use App\Models\ShuDistribution;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ShuDistributionResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static bool $isScopedToTenant = true;

    protected static ?string $model = ShuDistribution::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Data Pembagian SHU';

    protected static ?string $pluralModelLabel = 'Data Pembagian SHU';

    protected static string|UnitEnum|null $navigationGroup = 'Sisa Hasil Usaha';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        $pending = static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'pending'));

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pembagian SHU yang menunggu verifikasi';
    }

    public static function form(Schema $schema): Schema
    {
        return ShuDistributionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ShuDistributionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShuDistributionsTable::configure($table);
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
            'index' => ListShuDistributions::route('/'),
            // 'create' => CreateShuDistribution::route('/create'),
            'view' => ViewShuDistribution::route('/{record}'),
            // 'edit' => EditShuDistribution::route('/{record}/edit'),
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
