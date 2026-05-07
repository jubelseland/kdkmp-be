<?php

namespace App\Filament\Pages;

use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use UnitEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;

class IncomeStatementReport extends Page
{
    use HasFiltersForm, HasPageShield;

    protected string $view = 'filament.pages.income-statement-report';

    public array $pageFilters = [];

    protected static ?string $slug = 'income-statement-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Laporan PHU';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 5;

    protected ?string $heading = 'Laporan Perhitungan Hasil Usaha';

    public function mount(): void
    {
        // Initialize pageFilters dengan default tahun ini jika belum ada
        if (empty($this->pageFilters)) {
            $this->pageFilters = [
                'start_date' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end_date' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ];
        }
    }

    public function getSubheading(): ?string
    {
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        $startFormatted = Carbon::parse($startDate)->format('d/m/Y');
        $endFormatted = Carbon::parse($endDate)->format('d/m/Y');

        return "Periode: {$startFormatted} - {$endFormatted}";
    }

    public function getIncomeStatementData(): array
    {
        $cooperativeId = filament()->getTenant()?->id;
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        if (!$cooperativeId) {
            return $this->getEmptyIncomeStatement($startDate, $endDate);
        }

        try {
            $service = new \App\Services\FinancialReportService();
            return $service->getIncomeStatement($cooperativeId, $startDate, $endDate);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error getting income statement: ' . $e->getMessage(), [
                'cooperative_id' => $cooperativeId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->getEmptyIncomeStatement($startDate, $endDate);
        }
    }

    protected function getEmptyIncomeStatement(string $startDate, string $endDate): array
    {
        return [
            'period_start' => $startDate,
            'period_end' => $endDate,
            'revenues' => [],
            'total_revenue' => 0,
            'cogs' => [],
            'total_cogs' => 0,
            'gross_profit' => 0,
            'expenses' => [],
            'total_expenses' => 0,
            'other_income' => [],
            'other_expenses' => [],
            'operating_income' => 0,
            'income_before_tax' => 0,
            'tax' => 0,
            'net_income' => 0,
            'other_comprehensive_income' => 0,
            'comprehensive_income' => 0,
            'shu' => 0,
        ];
    }

    public function getFilterStartDate(): string
    {
        $filters = $this->pageFilters ?? [];
        $startDate = $filters['start_date'] ?? Carbon::now()->startOfYear();

        if ($startDate instanceof \Carbon\Carbon) {
            return $startDate->format('Y-m-d');
        } elseif (is_string($startDate)) {
            try {
                return Carbon::parse($startDate)->format('Y-m-d');
            } catch (\Exception $e) {
                return Carbon::now()->startOfYear()->format('Y-m-d');
            }
        }

        return Carbon::now()->startOfYear()->format('Y-m-d');
    }

    public function getFilterEndDate(): string
    {
        $filters = $this->pageFilters ?? [];
        $endDate = $filters['end_date'] ?? Carbon::now()->endOfYear();

        if ($endDate instanceof \Carbon\Carbon) {
            return $endDate->format('Y-m-d');
        } elseif (is_string($endDate)) {
            try {
                return Carbon::parse($endDate)->format('Y-m-d');
            } catch (\Exception $e) {
                return Carbon::now()->endOfYear()->format('Y-m-d');
            }
        }

        return Carbon::now()->endOfYear()->format('Y-m-d');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih periode untuk melihat laporan perhitungan hasil usaha')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfYear())
                            ->maxDate(fn($get) => $get('end_date') ?? Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function () {
                                $this->dispatch('filtersUpdated');
                                $this->dispatch('$refresh');
                            }),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now()->endOfYear())
                            ->minDate(fn($get) => $get('start_date'))
                            ->maxDate(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function () {
                                $this->dispatch('filtersUpdated');
                                $this->dispatch('$refresh');
                            }),
                    ])
                    ->columns(2),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Filter Periode Action
            \Filament\Actions\Action::make('filter_period')
                ->label('Filter Periode')
                ->icon('heroicon-o-funnel')
                ->form([
                    \Filament\Forms\Components\Select::make('period')
                        ->label('Pilih Periode')
                        ->placeholder('Pilih salah satu opsi')
                        ->options([
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default(fn() => $this->getCurrentPeriod())
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('start_date', null);
                                $set('end_date', null);
                            } else {
                                // Set default dates from current filters
                                $set('start_date', $this->getFilterStartDate());
                                $set('end_date', $this->getFilterEndDate());
                            }
                        }),
                    \Filament\Forms\Components\DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->default(fn() => $this->getFilterStartDate())
                        ->maxDate(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('end_date') ?: now())
                        ->maxDate(now())
                        ->visible(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom'),
                    \Filament\Forms\Components\DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->default(fn() => $this->getFilterEndDate())
                        ->minDate(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->visible(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Filter Periode Laporan')
                ->modalDescription('Pilih periode untuk melihat laporan perhitungan hasil usaha')
                ->action(function (array $data) {
                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'custom') {
                        if (!$startDate || !$endDate) {
                            \Filament\Notifications\Notification::make()
                                ->title('Error')
                                ->body('Tanggal mulai dan tanggal akhir harus diisi.')
                                ->danger()
                                ->send();
                            return;
                        }
                        $this->pageFilters['start_date'] = Carbon::parse($startDate)->format('Y-m-d');
                        $this->pageFilters['end_date'] = Carbon::parse($endDate)->format('Y-m-d');
                    } else {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $this->pageFilters['start_date'] = $dateRange['start'];
                        $this->pageFilters['end_date'] = $dateRange['end'];
                    }

                    // Trigger update untuk Livewire component
                    // Dispatch event dengan parameter untuk update component
                    $this->dispatch(
                        'filtersUpdated',
                        startDate: $this->pageFilters['start_date'],
                        endDate: $this->pageFilters['end_date']
                    );

                    // Force page refresh untuk update wire:key di view
                    // Ini akan membuat Livewire component ter-re-mount dengan props baru
                    $this->dispatch('$refresh');

                    \Filament\Notifications\Notification::make()
                        ->title('Filter Diperbarui')
                        ->body('Periode laporan telah diperbarui.')
                        ->success()
                        ->send();
                }),
            \Filament\Actions\Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    \Filament\Forms\Components\Select::make('period')
                        ->label('Pilih Periode')
                        ->placeholder('Pilih salah satu opsi')
                        ->options([
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default('this_month')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('start_date', null);
                                $set('end_date', null);
                            }
                        }),
                    \Filament\Forms\Components\DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->maxDate(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('end_date') ?: now())
                        ->maxDate(now())
                        ->visible(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom'),
                    \Filament\Forms\Components\DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->minDate(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->visible(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn(\Filament\Schemas\Components\Utilities\Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Export Laporan PHU')
                ->modalDescription('Pilih periode untuk export data laporan perhitungan hasil usaha')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    // Hitung start_date dan end_date berdasarkan periode
                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'custom') {
                        if (!$startDate || !$endDate) {
                            throw new \Exception('Tanggal mulai dan tanggal akhir harus diisi.');
                        }
                        $startDate = Carbon::parse($startDate)->format('Y-m-d');
                        $endDate = Carbon::parse($endDate)->format('Y-m-d');
                    } else {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    $fileName = 'Laporan_PHU_' . Carbon::parse($startDate)->format('Y-m-d') . '_to_' . Carbon::parse($endDate)->format('Y-m-d') . '.xlsx';

                    return \Maatwebsite\Excel\Facades\Excel::download(
                        new \App\Exports\IncomeStatementExport($cooperativeId, $startDate, $endDate),
                        $fileName
                    );
                }),
        ];
    }

    protected function getDateRangeFromPeriod(string $period): array
    {
        return match ($period) {
            'this_month' => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => Carbon::now()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
        };
    }

    protected function getCurrentPeriod(): string
    {
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        // Check if matches predefined periods
        // this_month: start of month to end of month
        if ($start->isSameDay(Carbon::now()->startOfMonth()) && $end->isSameDay(Carbon::now()->endOfMonth())) {
            return 'this_month';
        }
        // this_year: start of year to end of year
        if ($start->isSameDay(Carbon::now()->startOfYear()) && $end->isSameDay(Carbon::now()->endOfYear())) {
            return 'this_year';
        }
        // last_month: start to end of last month
        if ($start->isSameDay(Carbon::now()->subMonth()->startOfMonth()) && $end->isSameDay(Carbon::now()->subMonth()->endOfMonth())) {
            return 'last_month';
        }
        // last_year: start to end of last year
        if ($start->isSameDay(Carbon::now()->subYear()->startOfYear()) && $end->isSameDay(Carbon::now()->subYear()->endOfYear())) {
            return 'last_year';
        }

        // If doesn't match any predefined period, return 'custom'
        return 'custom';
    }
}
