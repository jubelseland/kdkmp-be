<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Enums\FollowUpStatus;
use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class MonitoringsRelationManager extends RelationManager
{
    protected static string $relationship = 'monitorings';

    protected static ?string $relatedResource = MonitoringResource::class;

    protected static ?string $title = 'Monitoring';

    protected static ?string $modelLabel = 'monitoring';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Monitoring';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        $done = $ownerRecord->monitorings()->where('status', MonitoringStatus::Sudah->value)->count();

        return Tab::make('Monitoring')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->badge((string) $done);
    }

    /**
     * Akun koperasi melihat monitoringnya lewat menu Hasil Monitoring, bukan tab profil koperasi.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = Auth::user();

        if ($user instanceof User && $user->isCooperativeUser()) {
            return false;
        }

        return parent::canViewForRecord($ownerRecord, $pageClass);
    }

    /**
     * Pembina tidak punya izin ubah master koperasi, jadi input BA LHP
     * dilakukan di halaman Lihat — jangan paksa relation manager read-only.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->heading('Riwayat Monitoring')
            ->emptyStateHeading('Belum ada catatan monitoring')
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->columns([
                TextColumn::make('reportingPeriod')
                    ->label('Periode')
                    ->formatStateUsing(fn (ReportingPeriod $state): string => $state->label())
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status Kunjungan')
                    ->badge()
                    ->formatStateUsing(fn (MonitoringStatus $state): string => $state->label())
                    ->color(fn (MonitoringStatus $state): string => $state->color()),
                TextColumn::make('visit_date')
                    ->label('Tanggal Kunjungan')
                    ->date('d M Y')
                    ->placeholder('-'),
                TextColumn::make('lhp_date')
                    ->label('Tanggal LHP')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('follow_up_due_at')
                    ->label('Batas TL')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('findings_count')
                    ->label('Temuan')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('open_findings_count')
                    ->label('TL terbuka')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->toggleable(),
                TextColumn::make('monev_team')
                    ->label('Tim Monev')
                    ->state(fn (CooperativeMonitoring $record): ?string => $record->monevTeamLabel())
                    ->placeholder('-')
                    ->limit(40)
                    ->tooltip(fn (TextColumn $column): ?string => mb_strlen((string) $column->getState()) > $column->getCharacterLimit()
                        ? $column->getState()
                        : null)
                    ->toggleable(),
                TextColumn::make('createdBy.name')
                    ->label('Dicatat Oleh')
                    ->placeholder('-'),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['reportingPeriod', 'createdBy'])->withCount([
                'findings',
                'findings as open_findings_count' => fn ($findingQuery) => $findingQuery->where('status', FollowUpStatus::Open->value),
            ]))
            ->defaultSort('reporting_period_id', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Monitoring'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
