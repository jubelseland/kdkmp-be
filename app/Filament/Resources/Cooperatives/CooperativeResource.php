<?php

namespace App\Filament\Resources\Cooperatives;

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Resources\Cooperatives\Pages\CreateCooperative;
use App\Filament\Resources\Cooperatives\Pages\EditCooperative;
use App\Filament\Resources\Cooperatives\Pages\ListCooperatives;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Filament\Resources\Cooperatives\RelationManagers\BusinessActivitiesRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringResultsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\OfficialsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\PerformanceAssessmentsRelationManager;
use App\Filament\Resources\Cooperatives\Schemas\CooperativeForm;
use App\Filament\Resources\Cooperatives\Schemas\CooperativeInfolist;
use App\Filament\Resources\Cooperatives\Schemas\CooperativeProfileInfolist;
use App\Filament\Resources\Cooperatives\Tables\CooperativesTable;
use App\Models\Cooperative;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CooperativeResource extends Resource
{
    protected static ?string $model = Cooperative::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Data Koperasi';

    protected static ?string $pluralModelLabel = 'Data Koperasi';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Koperasi';

    protected static ?int $navigationSort = 1;

    /**
     * Di panel koperasi, menu Data Koperasi langsung membuka profil tanpa singgah di daftar.
     */
    public static function getNavigationUrl(): string
    {
        $profile = static::ownProfileForCurrentUser();

        return $profile
            ? static::getUrl('view', ['record' => $profile])
            : parent::getNavigationUrl();
    }

    /**
     * Koperasi milik pengelola yang sedang masuk, bila halaman Data Koperasi cukup menampilkan
     * profilnya. Superadmin tetap melihat daftar karena mengelola banyak koperasi.
     */
    public static function ownProfileForCurrentUser(): ?Cooperative
    {
        $tenant = Filament::getTenant();
        $user = Auth::user();

        if (
            ! CooperativeMenu::isCooperativePanel()
            || ! $tenant instanceof Cooperative
            || ! $user instanceof User
            || $user->isSuperAdmin()
            || $user->hasRole('super_admin')
            || ! static::canView($tenant)
        ) {
            return null;
        }

        return $tenant;
    }

    public static function form(Schema $schema): Schema
    {
        return CooperativeForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        // Panel pengelola koperasi menampilkan profil berupa kartu yang bisa diubah satu per satu.
        return CooperativeMenu::isCooperativePanel()
            ? CooperativeProfileInfolist::configure($schema)
            : CooperativeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CooperativesTable::configure($table);
    }

    public static function getRelations(): array
    {
        $relations = [
            OfficialsRelationManager::class,
            BusinessActivitiesRelationManager::class,
            DocumentsRelationManager::class,
            'monitorings' => MonitoringsRelationManager::class,
            PerformanceAssessmentsRelationManager::class,
        ];

        // Di panel pengelola koperasi, Dokumen berada tepat di sebelah tab Profil, disusul
        // Hasil Monitoring.
        if (CooperativeMenu::isCooperativePanel()) {
            return [
                DocumentsRelationManager::class,
                MonitoringResultsRelationManager::KEY => MonitoringResultsRelationManager::class,
                ...array_filter($relations, fn (string $manager): bool => $manager !== DocumentsRelationManager::class),
            ];
        }

        return $relations;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCooperatives::route('/'),
            'create' => CreateCooperative::route('/create'),
            'view' => ViewCooperative::route('/{record}'),
            'edit' => EditCooperative::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $panelId = Filament::getCurrentPanel()?->getId();

        return match ($panelId) {
            // Superadmin & panel admin KDKMP: hanya koperasi Merah Putih
            'superadmin', 'admin' => $query->where('type', CooperativeType::KDKMP->value),

            // Superadmin umum & panel koperasi konvensional: hanya koperasi umum
            'superadmin-umum', 'koperasi' => $query->where('type', CooperativeType::Umum->value),

            // Pimpinan: portal eksekutif KDKMP, read-only
            'pimpinan' => $query->where('type', CooperativeType::KDKMP->value),

            default => $query,
        };
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
