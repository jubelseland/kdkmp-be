<?php

namespace App\Filament\Pimpinan\Pages;

use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryChart;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryStats;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkIndicatorDistribution;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkInfo;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkMvpStats;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use App\Models\CooperativePerformanceAssessment;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\KkpkkOverviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Hasil 6 indikator kinerja per KDKMP: filter periode/kecamatan/koperasi/indikator di atas,
 * semua kartu dan tabel membaca filter yang sama.
 */
class KkpkkOverview extends Page implements HasActions, HasTable
{
    use HasFiltersForm {
        updatedFilters as storeFiltersInSession;
    }
    use InteractsWithActions;
    use InteractsWithTable {
        InteractsWithTable::normalizeTableFilterValuesFromQueryString insteadof HasFiltersForm;
    }

    protected static ?string $title = 'Indikator Kinerja';

    protected static ?string $navigationLabel = 'KKPKK';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = -1;

    protected static ?string $slug = 'kkpkk';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->can('ViewAny:CooperativePerformanceAssessment') || $user->can('ViewAny:Cooperative'));
    }

    public function mount(): void
    {
        if ($this->filters === null) {
            $this->filters = ['reporting_period_id' => ReportingPeriod::resolveDefault()?->id];
            $this->getFiltersForm()->fill($this->filters);
        }
    }

    public function getHeading(): string
    {
        return 'Indikator Kinerja KDKMP';
    }

    public function getSubheading(): ?string
    {
        return 'Enam indikator kinerja yang dipakai saat ini. Penilaian lengkap KKPKK belum diaktifkan.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Select::make('reporting_period_id')
                        ->label('Periode (Triwulan)')
                        ->placeholder('Semua periode (terbaru tiap KDKMP)')
                        ->options(fn (): array => ReportingPeriod::optionsForSelect())
                        ->searchable()
                        ->native(false),
                    Select::make('district_id')
                        ->label('Kecamatan')
                        ->placeholder('Semua kecamatan')
                        ->options(fn (): array => app(KdkmpOverviewService::class)
                            ->perDistrict()
                            ->pluck('district', 'district_id')
                            ->all())
                        ->searchable()
                        ->native(false)
                        ->afterStateUpdated(fn (Set $set) => $set('cooperative_id', null)),
                    Select::make('cooperative_id')
                        ->label('Koperasi')
                        ->placeholder('Semua koperasi')
                        ->options(fn (Get $get): array => Cooperative::query()
                            ->kdkmp()
                            ->when(
                                filled($get('district_id')),
                                fn (Builder $query) => $query->whereHas(
                                    'village',
                                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $get('district_id')),
                                ),
                            )
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->native(false),
                    Select::make('indicator')
                        ->label('Indikator')
                        ->placeholder('Semua indikator (skor gabungan)')
                        ->options(PerformanceIndicator::options())
                        ->native(false),
                ])
                ->columns(['md' => 2, 'xl' => 4])
                ->columnSpanFull(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            Grid::make(1)->schema(fn (): array => $this->getWidgetsSchemaComponents([
                PimpinanKkpkkMvpStats::class,
                PimpinanKkpkkCategoryStats::class,
                PimpinanKkpkkIndicatorDistribution::class,
            ])),
            EmbeddedTable::make(),
            Grid::make(1)->schema(fn (): array => $this->getWidgetsSchemaComponents([
                PimpinanKkpkkCategoryChart::class,
                PimpinanKkpkkInfo::class,
            ])),
        ]);
    }

    public function updatedFilters(): void
    {
        $this->storeFiltersInSession();
        $this->resetTable();
    }

    #[On('kkpkk-filter-category')]
    public function filterByCategory(?string $category = null): void
    {
        $this->filters = [
            ...($this->filters ?? []),
            'category' => HealthCategory::tryFrom((string) $category)?->value,
        ];

        $this->storeFiltersInSession();
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CooperativePerformanceAssessment::query()
                ->with(['cooperative.village.district', 'reportingPeriod'])
                ->whereIn('id', $this->tableRows()->keys()->all() ?: [0]))
            ->heading('Hasil penilaian per KDKMP')
            ->description(fn (): string => ($category = $this->activeCategory()) === null
                ? 'Klik nama koperasi untuk membuka profilnya.'
                : 'Hanya KDKMP kategori '.$category->label().'. Klik kartu yang sama untuk menampilkan semua.')
            ->columns([
                TextColumn::make('cooperative.name')
                    ->label('Nama KDKMP')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->url(fn (CooperativePerformanceAssessment $record): string => CooperativeResource::getUrl('view', ['record' => $record->cooperative_id])),
                TextColumn::make('cooperative.village.district.name')
                    ->label('Kecamatan')
                    ->placeholder('Tidak dipetakan'),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (CooperativePerformanceAssessment $record): ?string => $record->reportingPeriod?->label())
                    ->toggleable(),
                TextColumn::make('score')
                    ->label('Skor')
                    ->state(fn (CooperativePerformanceAssessment $record): ?string => ($row = $this->tableRows()->get($record->id)) === null
                        ? null
                        : number_format((float) $row['score'], 1, ',', '.').'%'),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->state(fn (CooperativePerformanceAssessment $record): ?string => $this->tableRows()->get($record->id)['category']?->label())
                    ->color(fn (CooperativePerformanceAssessment $record): string => $this->tableRows()->get($record->id)['category']?->color() ?? 'gray'),
                ...$this->indicatorColumns(),
                TextColumn::make('weak_indicators')
                    ->label('Catatan')
                    ->state(function (CooperativePerformanceAssessment $record): ?string {
                        $weak = $this->tableRows()->get($record->id)['weak_indicators'] ?? [];

                        return $weak === [] ? null : count($weak).' indikator Tidak Sehat';
                    })
                    ->tooltip(fn (CooperativePerformanceAssessment $record): ?string => ($weak = $this->tableRows()->get($record->id)['weak_indicators'] ?? []) === []
                        ? null
                        : implode(', ', $weak))
                    ->color('danger')
                    ->placeholder('-'),
            ])
            ->recordActions([
                Action::make('viewCooperative')
                    ->label('Profil')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (CooperativePerformanceAssessment $record): string => CooperativeResource::getUrl('view', ['record' => $record->cooperative_id])),
            ])
            ->defaultSort('mvp_score_percent')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada penilaian')
            ->emptyStateDescription('Penilaian diisi petugas di profil koperasi, tab Kinerja.');
    }

    /**
     * Satu kolom badge per indikator; hanya indikator terpilih bila difilter.
     *
     * @return list<TextColumn>
     */
    private function indicatorColumns(): array
    {
        return collect(PerformanceIndicator::cases())
            ->map(fn (PerformanceIndicator $indicator): TextColumn => TextColumn::make("indicator_{$indicator->value}")
                ->label($indicator->shortLabel())
                ->tooltip($indicator->label())
                ->badge()
                ->state(fn (CooperativePerformanceAssessment $record): ?string => $this->indicatorCategory($record, $indicator)?->label())
                ->color(fn (CooperativePerformanceAssessment $record): string => $this->indicatorCategory($record, $indicator)?->color() ?? 'gray')
                ->placeholder('-')
                ->visible(fn (): bool => in_array(
                    $indicator,
                    app(KkpkkOverviewService::class)->indicatorsFor($this->activeIndicator()),
                    true,
                )))
            ->all();
    }

    private function indicatorCategory(CooperativePerformanceAssessment $record, PerformanceIndicator $indicator): ?HealthCategory
    {
        return $this->tableRows()->get($record->id)['indicator_categories'][$indicator->value] ?? null;
    }

    /**
     * Baris hasil sesuai filter halaman (+ filter kategori dari kartu).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function tableRows(): Collection
    {
        $rows = app(KkpkkOverviewService::class)->assessmentRows(
            $this->activePeriod(),
            $this->filterInt('district_id'),
            $this->filterInt('cooperative_id'),
            $this->activeIndicator(),
        );

        $category = $this->activeCategory();

        return $category === null
            ? $rows
            : $rows->filter(fn (array $row): bool => $row['category'] === $category);
    }

    private function activePeriod(): ?ReportingPeriod
    {
        $periodId = $this->filterInt('reporting_period_id');

        return $periodId === null ? null : ReportingPeriod::query()->find($periodId);
    }

    private function activeIndicator(): ?PerformanceIndicator
    {
        return PerformanceIndicator::tryFrom((string) ($this->filters['indicator'] ?? ''));
    }

    private function activeCategory(): ?HealthCategory
    {
        return HealthCategory::tryFrom((string) ($this->filters['category'] ?? ''));
    }

    private function filterInt(string $key): ?int
    {
        $value = $this->filters[$key] ?? null;

        return filled($value) ? (int) $value : null;
    }
}
