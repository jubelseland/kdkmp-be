<?php

namespace App\Filament\Pimpinan\Pages;

use App\Enums\MonitoringStatus;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringCoverageChart;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringCoverageStats;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendChart;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendStats;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\Cooperative;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\MonitoringOverviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class MonitoringOverview extends Page implements HasActions, HasTable
{
    use InteractsWithActions;
    use InteractsWithTable;

    protected string $view = 'filament.pimpinan.pages.monitoring-overview';

    protected static ?string $title = 'Monitoring Kinerja';

    protected static ?string $navigationLabel = 'Monitoring';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = -3;

    protected static ?string $slug = 'monitoring';

    #[Url]
    public ?int $reporting_period_id = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->can('ViewAny:CooperativeMonitoring');
    }

    public function mount(): void
    {
        $this->reporting_period_id ??= ReportingPeriod::resolveDefault()?->id;
    }

    public function getHeading(): string
    {
        return 'Monitoring Kinerja KDKMP';
    }

    public function getSubheading(): ?string
    {
        return 'Berapa banyak KDKMP yang sudah dimonitor tiap triwulan, plus perbandingan dengan triwulan sebelumnya.';
    }

    /**
     * @return array<class-string | WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            PimpinanMonitoringCoverageStats::class,
            PimpinanMonitoringCoverageChart::class,
            PimpinanMonitoringTrendStats::class,
            PimpinanMonitoringTrendChart::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'reportingPeriodId' => $this->reporting_period_id,
            'districtId' => $this->resolveDistrictId(),
        ];
    }

    public function table(Table $table): Table
    {
        $service = app(MonitoringOverviewService::class);
        $period = $this->resolvePeriod();

        $query = $service->listQuery();

        if ($period !== null) {
            $query = $service->withPeriodMonitoring($query, $period);
        }

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('name')
                    ->label('Nama KDKMP')
                    ->searchable()
                    ->sortable()
                    ->url(fn (Cooperative $record): string => CooperativeResource::getUrl('view', ['record' => $record])),
                TextColumn::make('village.district.name')
                    ->label('Kecamatan')
                    ->placeholder('Tidak dipetakan')
                    ->sortable(),
                TextColumn::make('village.name')
                    ->label('Desa/Kelurahan')
                    ->placeholder('Tidak dipetakan')
                    ->toggleable(),
                TextColumn::make('monitoring_status')
                    ->label('Status Monitoring')
                    ->badge()
                    ->state(function (Cooperative $record) use ($service, $period): string {
                        if ($period === null) {
                            return '—';
                        }

                        return $service->statusFor($record, $period)?->label() ?? 'Belum dimonitor';
                    })
                    ->color(function (Cooperative $record) use ($service, $period): string {
                        if ($period === null) {
                            return 'gray';
                        }

                        return $service->statusFor($record, $period)?->color() ?? 'warning';
                    }),
                TextColumn::make('visit_date')
                    ->label('Tanggal Kunjungan')
                    ->state(function (Cooperative $record) use ($period): ?string {
                        if ($period === null) {
                            return null;
                        }

                        $monitoring = $record->monitorings->firstWhere('reporting_period_id', $period->id);

                        return $monitoring?->visit_date?->format('d M Y');
                    })
                    ->placeholder('-'),
                TextColumn::make('monev_team')
                    ->label('Tim Monev')
                    ->state(function (Cooperative $record) use ($period): ?string {
                        if ($period === null) {
                            return null;
                        }

                        return $record->monitorings
                            ->firstWhere('reporting_period_id', $period->id)
                            ?->monevTeamLabel();
                    })
                    ->placeholder('-')
                    ->limit(40)
                    ->tooltip(fn (TextColumn $column): ?string => mb_strlen((string) $column->getState()) > $column->getCharacterLimit()
                        ? $column->getState()
                        : null)
                    ->toggleable(),
                TextColumn::make('recorded_by')
                    ->label('Dicatat Oleh')
                    ->state(function (Cooperative $record) use ($period): ?string {
                        if ($period === null) {
                            return null;
                        }

                        return $record->monitorings->firstWhere('reporting_period_id', $period->id)?->createdBy?->name;
                    })
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('district_id')
                    ->label('Kecamatan')
                    ->options(fn (): array => app(KdkmpOverviewService::class)
                        ->perDistrict()
                        ->pluck('district', 'district_id')
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): Builder {
                        $districtId = $data['value'] ?? null;

                        if (blank($districtId)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'village',
                            fn (Builder $villageQuery): Builder => $villageQuery->where('district_id', $districtId),
                        );
                    }),
                Filter::make('monitoring_status')
                    ->label('Status monitoring')
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'sudah' => 'Sudah dimonitor',
                                'belum' => 'Belum dimonitor',
                            ])
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $status = $data['status'] ?? null;
                        $period = $this->resolvePeriod();

                        if (blank($status) || $period === null) {
                            return $query;
                        }

                        if ($status === 'sudah') {
                            return $query->whereHas(
                                'monitorings',
                                fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                    ->where('reporting_period_id', $period->id)
                                    ->where('status', MonitoringStatus::Sudah->value),
                            );
                        }

                        return $query->whereDoesntHave(
                            'monitorings',
                            fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                ->where('reporting_period_id', $period->id)
                                ->where('status', MonitoringStatus::Sudah->value),
                        );
                    }),
            ])
            ->recordActions([
                Action::make('viewMonitoring')
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn (Cooperative $record): bool => $this->monitoringDetailUrl($record, $period) !== null)
                    ->url(fn (Cooperative $record): ?string => $this->monitoringDetailUrl($record, $period)),
                Action::make('view')
                    ->label('Profil')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (Cooperative $record): string => CooperativeResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('selectPeriod')
                ->label(fn (): string => $this->resolvePeriod()?->label() ?? 'Pilih periode')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->button()
                ->outlined()
                ->color('gray')
                ->form([
                    Select::make('reporting_period_id')
                        ->label('Periode (Triwulan)')
                        ->options(fn (): array => ReportingPeriod::optionsForSelect())
                        ->default($this->reporting_period_id)
                        ->required()
                        ->searchable()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $this->reporting_period_id = filled($data['reporting_period_id'] ?? null)
                        ? (int) $data['reporting_period_id']
                        : null;
                    $this->resetTable();
                }),
        ];
    }

    private function monitoringDetailUrl(Cooperative $cooperative, ?ReportingPeriod $period): ?string
    {
        $monitoring = $period === null
            ? null
            : $cooperative->monitorings->firstWhere('reporting_period_id', $period->id);

        return $monitoring === null
            ? null
            : MonitoringResource::getUrl('view', ['cooperative' => $cooperative, 'record' => $monitoring]);
    }

    private function resolvePeriod(): ?ReportingPeriod
    {
        if ($this->reporting_period_id === null) {
            return null;
        }

        return ReportingPeriod::query()->find($this->reporting_period_id);
    }

    private function resolveDistrictId(): ?int
    {
        $districtId = $this->tableFilters['district_id']['value'] ?? null;

        return filled($districtId) ? (int) $districtId : null;
    }
}
