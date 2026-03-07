<?php

namespace App\Filament\Superadmin\Resources\AdminVerifications;

use App\Filament\Superadmin\Resources\AdminVerifications\Pages\ListAdminVerifications;
use App\Filament\Superadmin\Resources\AdminVerifications\Tables\AdminVerificationsTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AdminVerificationResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Verifikasi Admin Koperasi';

    protected static ?string $pluralModelLabel = 'Verifikasi Admin Koperasi';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Pengguna';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return AdminVerificationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdminVerifications::route('/'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $pendingCount = static::getModel()::query()
            ->whereNotNull('cooperative_id')
            ->whereHas('roles')
            ->where('status', User::STATUS_PENDING)
            ->count();

        return $pendingCount > 0 ? (string) $pendingCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pendaftaran admin koperasi menunggu persetujuan';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereNotNull('cooperative_id')
            ->whereHas('roles');
    }
}
