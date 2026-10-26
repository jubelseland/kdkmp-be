<?php

namespace App\Filament\Pimpinan\Pages;

use App\Enums\MonitoringAspect;
use App\Filament\Pimpinan\Widgets\PimpinanPembinaanFilterCards;
use App\Filament\Pimpinan\Widgets\PimpinanPembinaanSummaryStats;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\PembinaanOverviewService;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class PembinaanOverview extends Page implements HasActions, HasTable
{
    use InteractsWithActions;
    use InteractsWithTable;

    protected string $view = 'filament.pimpinan.pages.pembinaan-overview';

    protected static ?string $title = 'Pembinaan & Tindak Lanjut';

    protected static ?string $navigationLabel = 'Pembinaan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static ?int $navigationSort = -2;

    protected static ?string $slug = 'pembinaan';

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
        return 'Pembinaan & Tindak Lanjut';
    }

    public function getSubheading(): ?string
    {
        return 'Status tindak lanjut tiap rekomendasi. Klik kartu untuk memfilter daftar di bawah.';
    }

    /**
     * @return array<class-string | WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            PimpinanPembinaanSummaryStats::class,
            PimpinanPembinaanFilterCards::class,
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
            'activeTableFilters' => $this->tableFilters,
        ];
    }

    #[On('pembinaan-filter-display-status')]
    public function filterByDisplayStatus(?string $status = null): void
    {
        $filters = $this->tableFilters ?? [];

        if (filled($status)) {
            $filters['display_status'] = ['value' => $status];
        } else {
            unset($filters['display_status']);
        }

        $this->tableFilters = $filters;
        $this->getTableFiltersForm()->fill($this->tableFilters);
        $this->handleTableFilterUpdates();
    }

    #[On('pembinaan-filter-aspect')]
    public function filterByAspect(?string $aspect = null): void
    {
        $filters = $this->tableFilters ?? [];

        if (filled($aspect)) {
            $filters['aspect'] = ['value' => $aspect];
        } else {
            unset($filters['aspect']);
        }

        $this->tableFilters = $filters;
        $this->getTableFiltersForm()->fill($this->tableFilters);
        $this->handleTableFilterUpdates();
    }

    #[On('pembinaan-reset-finding-filters')]
    public function resetFindingFilters(): void
    {
        $this->resetTableFiltersForm();
    }

    public function table(Table $table): Table
    {
        $service = app(PembinaanOverviewService::class);

        return $table
            ->query(
                $service->findingsQuery($this->resolvePeriod())
                    ->with([
                        'monitoring.cooperative.village.district',
                        'monitoring.reportingPeriod',
                        'latestSubmission',
                    ]),
            )
            ->columns([
                TextColumn::make('monitoring.cooperative.name')
                    ->label('KDKMP')
                    ->searchable()
                    ->sortable()
                    ->url(fn (CooperativeMonitoringFinding $record): ?string => filled($record->monitoring?->cooperative_id)
                        ? CooperativeResource::getUrl('view', ['record' => $record->monitoring->cooperative_id])
                        : null),
                TextColumn::make('monitoring.cooperative.village.district.name')
                    ->label('Kecamatan')
                    ->placeholder('Tidak dipetakan')
                    ->toggleable(),
                TextColumn::make('monitoring.reportingPeriod')
                    ->label('Periode')
                    ->formatStateUsing(fn ($state): string => $state?->label() ?? '—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('aspect')
                    ->label('Aspek')
                    ->badge()
                    ->formatStateUsing(fn (?MonitoringAspect $state): string => $state?->label() ?? '—'),
                TextColumn::make('finding')
                    ->label('Temuan')
                    ->limit(60)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('recommendation')
                    ->label('Rekomendasi')
                    ->limit(60)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('display_status')
                    ->label('Status TL')
                    ->badge()
                    ->state(fn (CooperativeMonitoringFinding $record): string => $record
                        ->displayStatus($record->monitoring?->follow_up_due_at)
                        ->label())
                    ->color(fn (CooperativeMonitoringFinding $record): string => $record
                        ->displayStatus($record->monitoring?->follow_up_due_at)
                        ->color()),
                TextColumn::make('evidence_path')
                    ->label('Bukti')
                    ->badge()
                    ->state(fn (CooperativeMonitoringFinding $record): string => $record->hasEvidence() ? 'Ada' : 'Belum')
                    ->color(fn (CooperativeMonitoringFinding $record): string => $record->hasEvidence() ? 'success' : 'gray')
                    ->url(fn (CooperativeMonitoringFinding $record): ?string => $record->evidence_url)
                    ->openUrlInNewTab()
                    ->toggleable(),
                TextColumn::make('monitoring.follow_up_due_at')
                    ->label('Batas TL')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->label('Selesai')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('display_status')
                    ->label('Status tindak lanjut')
                    ->options(fn (): array => $service->displayStatusFilterOptions())
                    ->query(function (Builder $query, array $data) use ($service): Builder {
                        $status = $data['value'] ?? null;

                        if (blank($status)) {
                            return $query;
                        }

                        return $service->applyDisplayStatusFilter($query, (string) $status);
                    }),
                SelectFilter::make('aspect')
                    ->label('Aspek KKPKK')
                    ->options(MonitoringAspect::options())
                    ->query(function (Builder $query, array $data): Builder {
                        $aspect = $data['value'] ?? null;

                        if (blank($aspect)) {
                            return $query;
                        }

                        return $query->where('aspect', $aspect);
                    }),
                SelectFilter::make('has_evidence')
                    ->label('Bukti TL')
                    ->options([
                        '1' => 'Sudah ada bukti',
                        '0' => 'Belum ada bukti',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === '1') {
                            return $query->whereNotNull('evidence_path')->where('evidence_path', '!=', '');
                        }

                        if ($value === '0') {
                            return $query->where(function (Builder $builder): void {
                                $builder->whereNull('evidence_path')->orWhere('evidence_path', '');
                            });
                        }

                        return $query;
                    }),
            ])
            ->toolbarActions([
                Action::make('tableHeading')
                    ->label('Daftar rekomendasi')
                    ->disabled()
                    ->color('gray')
                    ->extraAttributes([
                        'class' => 'fi-ta-inline-heading pointer-events-none !cursor-default !border-transparent !bg-transparent !shadow-none !ring-0 !opacity-100',
                    ]),
            ])
            ->recordActions([
                Action::make('viewMonitoring')
                    ->label('Detail Monitoring')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->url(fn (CooperativeMonitoringFinding $record): ?string => $record->monitoring !== null
                        ? MonitoringResource::getUrl('view', [
                            'cooperative' => $record->monitoring->cooperative_id,
                            'record' => $record->monitoring,
                        ])
                        : null),
                Action::make('viewCooperative')
                    ->label('Profil')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (CooperativeMonitoringFinding $record): ?string => filled($record->monitoring?->cooperative_id)
                        ? CooperativeResource::getUrl('view', ['record' => $record->monitoring->cooperative_id])
                        : null),
            ])
            ->defaultSort('id', 'desc')
            ->deferFilters(false)
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada rekomendasi')
            ->emptyStateDescription('Rekomendasi muncul setelah monitoring selesai diisi dan memuat temuan.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('selectPeriod')
                ->label(fn (): string => $this->resolvePeriod()?->label() ?? 'Semua periode')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->button()
                ->outlined()
                ->color('gray')
                ->form([
                    Select::make('reporting_period_id')
                        ->label('Periode (Triwulan)')
                        ->placeholder('Semua periode')
                        ->options(fn (): array => ReportingPeriod::optionsForSelect())
                        ->default($this->reporting_period_id)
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

    private function resolvePeriod(): ?ReportingPeriod
    {
        if ($this->reporting_period_id === null) {
            return null;
        }

        return ReportingPeriod::query()->find($this->reporting_period_id);
    }
}
