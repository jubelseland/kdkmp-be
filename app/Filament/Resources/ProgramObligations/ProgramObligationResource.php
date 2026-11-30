<?php

namespace App\Filament\Resources\ProgramObligations;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\ProgramObligations\Pages\ListProgramObligations;
use App\Filament\Resources\ProgramObligations\Tables\ProgramObligationsTable;
use App\Models\ProgramObligation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProgramObligationResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = ProgramObligation::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $recordTitleAttribute = 'installment_number';

    protected static ?string $navigationLabel = 'Jadwal Cicilan';

    protected static ?string $pluralModelLabel = 'Jadwal Cicilan';

    protected static string|UnitEnum|null $navigationGroup = 'Program Tabungan';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah tagihan yang belum dibayar';
    }

    public static function form(Schema $schema): Schema
    {
        // Tidak perlu form karena obligations dibuat otomatis
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return ProgramObligationsTable::configure($table);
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
            'index' => ListProgramObligations::route('/'),
            // Tidak ada create/edit karena obligations dibuat otomatis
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
