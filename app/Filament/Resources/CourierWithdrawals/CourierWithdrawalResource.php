<?php

namespace App\Filament\Resources\CourierWithdrawals;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\CourierWithdrawals\Pages\CreateCourierWithdrawal;
use App\Filament\Resources\CourierWithdrawals\Pages\EditCourierWithdrawal;
use App\Filament\Resources\CourierWithdrawals\Pages\ListCourierWithdrawals;
use App\Filament\Resources\CourierWithdrawals\Schemas\CourierWithdrawalForm;
use App\Filament\Resources\CourierWithdrawals\Tables\CourierWithdrawalsTable;
use App\Models\CourierWithdrawal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CourierWithdrawalResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = CourierWithdrawal::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Pengajuan Tarik Saldo';

    protected static ?string $recordTitleAttribute = 'withdrawal_number';

    protected static ?string $pluralModelLabel = 'pengajuan tarik saldo';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Kurir';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        // Show count of pending withdrawals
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
        return CourierWithdrawalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourierWithdrawalsTable::configure($table);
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
            'index' => ListCourierWithdrawals::route('/'),
            // Disable create - withdrawals created via API only
            // 'create' => CreateCourierWithdrawal::route('/create'),
            // 'edit' => EditCourierWithdrawal::route('/{record}/edit'),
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
