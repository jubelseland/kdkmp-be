<?php

namespace App\Filament\Resources\MonitoringResults;

use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringResultsRelationManager;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Schemas\MonitoringInfolist;
use App\Filament\Resources\MonitoringResults\Pages\ListMonitoringResults;
use App\Filament\Resources\MonitoringResults\Pages\ViewMonitoringResult;
use App\Filament\Resources\MonitoringResults\RelationManagers\FindingsRelationManager;
use App\Filament\Resources\MonitoringResults\Tables\MonitoringResultsTable;
use App\Models\CooperativeMonitoring;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Hasil monitoring dinas untuk koperasi yang dimonitor (read-only, panel admin KDKMP).
 * Akses lewat permission View/ViewAny:CooperativeMonitoring pada role koperasi (Shield).
 */
class MonitoringResultResource extends Resource
{
    protected static ?string $model = CooperativeMonitoring::class;

    protected static bool $isScopedToTenant = true;

    protected static ?string $tenantRelationshipName = 'monitorings';

    protected static ?string $tenantOwnershipRelationshipName = 'cooperative';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Hasil Monitoring';

    protected static ?string $modelLabel = 'hasil monitoring';

    protected static ?string $pluralModelLabel = 'Hasil Monitoring';

    protected static ?string $slug = 'hasil-monitoring';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Koperasi';

    public static function canAccess(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'admin' && parent::canAccess();
    }

    /**
     * Akun koperasi membuka hasil monitoring lewat tab di profil Data Koperasi. Menu tersendiri
     * hanya muncul bila tab itu tidak tersedia, misalnya tanpa izin melihat profil koperasi.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return static::profileTabUrl() === null && parent::shouldRegisterNavigation();
    }

    public static function profileTabUrl(): ?string
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isCooperativeUser() || ! static::canAccess()) {
            return null;
        }

        $profile = CooperativeResource::ownProfileForCurrentUser();

        return $profile
            ? CooperativeResource::getUrl('view', [
                'record' => $profile,
                'relation' => MonitoringResultsRelationManager::KEY,
            ])
            : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return MonitoringInfolist::configure($schema, withFindings: false);
    }

    public static function table(Table $table): Table
    {
        return MonitoringResultsTable::configure($table);
    }

    /**
     * Hanya kunjungan yang sudah dilakukan — catatan "belum dimonitor" tidak relevan untuk koperasi.
     * Batas tenant ditulis eksplisit (selain global scope Filament) karena ini catatan internal dinas.
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        return parent::getEloquentQuery()
            ->where('status', MonitoringStatus::Sudah->value)
            ->when(
                $tenant !== null,
                fn (Builder $query): Builder => $query->where('cooperative_id', $tenant->getKey()),
                fn (Builder $query): Builder => $query->whereRaw('0 = 1'),
            );
    }

    public static function getRelations(): array
    {
        return [
            FindingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMonitoringResults::route('/'),
            'view' => ViewMonitoringResult::route('/{record}'),
        ];
    }
}
