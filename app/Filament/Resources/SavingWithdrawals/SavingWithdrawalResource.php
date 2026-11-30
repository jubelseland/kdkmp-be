<?php

namespace App\Filament\Resources\SavingWithdrawals;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\SavingWithdrawals\Pages\CreateSavingWithdrawal;
use App\Filament\Resources\SavingWithdrawals\Pages\EditSavingWithdrawal;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Filament\Resources\SavingWithdrawals\Schemas\SavingWithdrawalForm;
use App\Filament\Resources\SavingWithdrawals\Tables\SavingWithdrawalsTable;
use App\Models\SavingWithdrawal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SavingWithdrawalResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = SavingWithdrawal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Pengajuan Penarikan';

    protected static ?string $recordTitleAttribute = 'bank_reference_number';

    protected static ?string $pluralModelLabel = 'pengajuan simpanan';

    protected static string|UnitEnum|null $navigationGroup = 'Simpanan';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'requested')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Permintaan penarikan menunggu persetujuan';
    }

    public static function form(Schema $schema): Schema
    {
        return SavingWithdrawalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingWithdrawalsTable::configure($table);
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
            'index' => ListSavingWithdrawals::route('/'),
            // 'create' => CreateSavingWithdrawal::route('/create'),
            // 'edit' => EditSavingWithdrawal::route('/{record}/edit'),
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
