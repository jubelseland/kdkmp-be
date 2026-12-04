<?php

namespace App\Filament\Superadmin\Resources\AdminVerifications;

use App\Enums\CooperativeType;
use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Superadmin\Resources\AdminVerifications\Pages\ListAdminVerifications;
use App\Filament\Superadmin\Resources\AdminVerifications\Tables\AdminVerificationsTable;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AdminVerificationResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = User::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Verifikasi Admin Koperasi';

    protected static ?string $pluralModelLabel = 'Verifikasi Admin Koperasi';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Pengguna';

    protected static ?int $navigationSort = 2;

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
        $pendingCount = static::cachedNavigationBadgeCount(
            fn () => static::getEloquentQuery()->where('status', User::STATUS_PENDING),
        );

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
        $query = parent::getEloquentQuery()
            ->whereNotNull('cooperative_id')
            ->whereHas('roles');

        $panelId = Filament::getCurrentPanel()?->getId();

        // Fallback jika konteks panel belum ter-set (mis. query awal): deteksi dari path URL.
        if ($panelId === null) {
            $path = request()->path();
            if (str_starts_with($path, 'superadmin-umum')) {
                $panelId = 'superadmin-umum';
            } elseif (str_starts_with($path, 'dinas') || str_starts_with($path, 'superadmin')) {
                $panelId = 'superadmin';
            }
        }

        if ($panelId === 'superadmin') {
            $query->whereHas('cooperative', fn (Builder $q) => $q->where('type', CooperativeType::KDKMP->value));
        } elseif ($panelId === 'superadmin-umum') {
            $query->whereHas('cooperative', fn (Builder $q) => $q->where('type', CooperativeType::Umum->value));
        }

        return $query;
    }
}
