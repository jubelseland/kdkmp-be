<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Enums\HealthCategory;
use App\Enums\PerformanceIndicator;
use App\Models\Cooperative;
use App\Models\CooperativePerformanceAssessment;
use App\Models\ReportingPeriod;
use App\Services\Pimpinan\PerformanceAssessmentService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PerformanceAssessmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'performanceAssessments';

    protected static ?string $title = 'Indikator Kinerja';

    protected static ?string $modelLabel = 'penilaian kinerja';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Indikator Kinerja';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        $count = $ownerRecord->performanceAssessments()->count();

        return Tab::make('Kinerja')
            ->icon(Heroicon::OutlinedScale)
            ->badge((string) $count);
    }

    /**
     * Pembina tidak punya izin ubah master koperasi, jadi input skor
     * dilakukan di halaman Lihat — jangan paksa relation manager read-only.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $indicatorSections = [];

        foreach (PerformanceIndicator::cases() as $indicator) {
            $indicatorSections[] = Section::make($indicator->label())
                ->schema([
                    TextInput::make("indicators.{$indicator->value}.numerator")
                        ->label($indicator->numeratorLabel())
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->minValue(0)
                        ->required()
                        ->numeric(),
                    TextInput::make("indicators.{$indicator->value}.denominator")
                        ->label($indicator->denominatorLabel())
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->minValue(1)
                        ->required()
                        ->numeric()
                        ->gt(0),
                ])
                ->columns(2)
                ->compact();
        }

        return $schema->components([
            Select::make('reporting_period_id')
                ->label('Periode')
                ->options(function (string $operation): array {
                    $query = ReportingPeriod::query()->orderByDesc('year')->orderByDesc('quarter');

                    if ($operation === 'create') {
                        /** @var Cooperative $owner */
                        $owner = $this->getOwnerRecord();
                        $query->whereNotIn(
                            'id',
                            $owner->performanceAssessments()->pluck('reporting_period_id'),
                        );
                    }

                    return $query->get()->mapWithKeys(
                        fn (ReportingPeriod $period): array => [$period->id => $period->label()],
                    )->all();
                })
                ->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated(),
            DatePicker::make('assessed_at')
                ->label('Tanggal Penilaian')
                ->default(now())
                ->required(),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(2)
                ->columnSpanFull(),
            Section::make('Enam indikator keuangan')
                ->description('Isi pembilang dan penyebut. Skor dihitung otomatis dari rasio tiap indikator.')
                ->schema($indicatorSections)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->heading('Riwayat penilaian indikator kinerja')
            ->emptyStateHeading('Belum ada penilaian')
            ->emptyStateIcon(Heroicon::OutlinedScale)
            ->columns([
                TextColumn::make('reportingPeriod')
                    ->label('Periode')
                    ->formatStateUsing(fn (ReportingPeriod $state): string => $state->label())
                    ->sortable(),
                TextColumn::make('mvp_score_percent')
                    ->label('Skor %')
                    ->numeric(decimalPlaces: 1)
                    ->suffix('%')
                    ->placeholder('-'),
                TextColumn::make('assessed_at')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->placeholder('-'),
                TextColumn::make('assessedBy.name')
                    ->label('Dinilai Oleh')
                    ->placeholder('-'),
                TextColumn::make('category_mix')
                    ->label('Ringkas kategori')
                    ->state(function (CooperativePerformanceAssessment $record): string {
                        $counts = $record->scores
                            ->groupBy(fn ($score) => $score->category->value)
                            ->map->count();

                        return collect(HealthCategory::cases())
                            ->map(function (HealthCategory $category) use ($counts): ?string {
                                $n = (int) ($counts[$category->value] ?? 0);

                                return $n > 0 ? "{$category->label()} {$n}" : null;
                            })
                            ->filter()
                            ->implode(' · ') ?: '-';
                    }),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['reportingPeriod', 'assessedBy', 'scores']))
            ->defaultSort('reporting_period_id', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Penilaian')
                    ->modalHeading('Penilaian Indikator Kinerja')
                    ->using(fn (array $data): CooperativePerformanceAssessment => $this->persistAssessment($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->fillForm(fn (CooperativePerformanceAssessment $record): array => $this->fillAssessmentForm($record))
                    ->using(function (CooperativePerformanceAssessment $record, array $data): CooperativePerformanceAssessment {
                        $data['reporting_period_id'] = $record->reporting_period_id;

                        return $this->persistAssessment($data);
                    }),
                DeleteAction::make(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fillAssessmentForm(CooperativePerformanceAssessment $record): array
    {
        $indicators = [];

        foreach ($record->scores as $score) {
            $indicators[$score->indicator->value] = [
                'numerator' => $score->numerator,
                'denominator' => $score->denominator,
            ];
        }

        return [
            'reporting_period_id' => $record->reporting_period_id,
            'assessed_at' => $record->assessed_at?->toDateString(),
            'notes' => $record->notes,
            'indicators' => $indicators,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistAssessment(array $data): CooperativePerformanceAssessment
    {
        /** @var Cooperative $owner */
        $owner = $this->getOwnerRecord();
        $period = ReportingPeriod::query()->find($data['reporting_period_id'] ?? null);

        if ($period === null) {
            throw ValidationException::withMessages([
                'reporting_period_id' => 'Periode wajib dipilih.',
            ]);
        }

        $inputs = [];

        foreach (PerformanceIndicator::cases() as $indicator) {
            $row = $data['indicators'][$indicator->value] ?? null;

            if (! is_array($row) || ! isset($row['numerator'], $row['denominator'])) {
                throw ValidationException::withMessages([
                    "indicators.{$indicator->value}.numerator" => "Indikator {$indicator->label()} wajib diisi.",
                ]);
            }

            $inputs[$indicator->value] = [
                'numerator' => $row['numerator'],
                'denominator' => $row['denominator'],
            ];
        }

        return app(PerformanceAssessmentService::class)->save(
            $owner,
            $period,
            $inputs,
            Auth::id(),
            $data['notes'] ?? null,
            isset($data['assessed_at']) ? (string) $data['assessed_at'] : null,
        );
    }
}
