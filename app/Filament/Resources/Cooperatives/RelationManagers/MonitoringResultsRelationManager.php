<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Enums\MonitoringStatus;
use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Filament\Resources\MonitoringResults\Tables\MonitoringResultsTable;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tab Hasil Monitoring pada profil koperasi untuk akun koperasi (read-only). Pasangannya untuk
 * dinas adalah {@see MonitoringsRelationManager}.
 */
class MonitoringResultsRelationManager extends RelationManager
{
    /** Kunci tab di URL (?relation=...). */
    public const KEY = 'hasil-monitoring';

    protected static string $relationship = 'monitorings';

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        $done = $ownerRecord->monitorings()->where('status', MonitoringStatus::Sudah->value)->count();

        return Tab::make('Hasil Monitoring')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->badge((string) $done);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return MonitoringResultResource::profileTabUrl() !== null
            && $ownerRecord->is(Filament::getTenant());
    }

    public function table(Table $table): Table
    {
        $viewUrl = fn (CooperativeMonitoring $record): string => MonitoringResultResource::getUrl('view', ['record' => $record]);

        return MonitoringResultsTable::configure($table)
            ->heading('Hasil Monitoring')
            ->description('Hasil kunjungan monitoring dari Dinas Koperasi, termasuk temuan dan rekomendasi yang perlu ditindaklanjuti.')
            // Kunjungan yang belum dilakukan adalah catatan internal dinas.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', MonitoringStatus::Sudah->value))
            ->recordUrl($viewUrl)
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->url($viewUrl),
            ]);
    }
}
