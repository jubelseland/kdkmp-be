<?php

namespace App\Filament\Resources\ProgramTransactions;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\ProgramTransactions\Pages\ListProgramTransactions;
use App\Filament\Resources\ProgramTransactions\Tables\ProgramTransactionsTable;
use App\Models\ProgramTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProgramTransactionResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = ProgramTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?string $navigationLabel = 'Laporan Transaksi';

    protected static ?string $pluralModelLabel = 'Laporan Transaksi';

    protected static string|UnitEnum|null $navigationGroup = 'Program Tabungan';

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(fn () => static::getModel()::where('confirmation_status', 'pending'));

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Transaksi menunggu konfirmasi';
    }

    public static function table(Table $table): Table
    {
        return ProgramTransactionsTable::configure($table);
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
            'index' => ListProgramTransactions::route('/'),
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
