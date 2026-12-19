<?php

namespace App\Filament\Pages;

use App\Exports\EquityStatementExport;
use App\Filament\Concerns\HasHubPageBreadcrumb;
use App\Models\ChartOfAccount;
use App\Models\JournalEntryDetail;
use App\Models\ShuPeriod;
use App\Services\FinancialReportService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class EquityStatementReport extends Page
{
    use HasFiltersForm, HasPageShield;
    use HasHubPageBreadcrumb;

    protected string $view = 'filament.pages.equity-statement-report';

    public array $pageFilters = [];

    protected static ?string $slug = 'equity-statement-report';

    protected static ?string $title = 'Laporan Perubahan Ekuitas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Laporan Perubahan Ekuitas';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 6;

    protected ?string $heading = 'Laporan Perubahan Ekuitas';

    public function mount(): void
    {
        // Initialize pageFilters dengan default bulan ini jika belum ada
        if (empty($this->pageFilters)) {
            $this->pageFilters = [
                'start_date' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end_date' => Carbon::now()->endOfMonth()->format('Y-m-d'),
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

    public function getFilterStartDate(): string
    {
        $filters = $this->pageFilters ?? [];
        $startDate = $filters['start_date'] ?? Carbon::now()->startOfMonth();

        if ($startDate instanceof Carbon) {
            return $startDate->format('Y-m-d');
        } elseif (is_string($startDate)) {
            try {
                return Carbon::parse($startDate)->format('Y-m-d');
            } catch (\Exception $e) {
                return Carbon::now()->startOfMonth()->format('Y-m-d');
            }
        }

        return Carbon::now()->startOfMonth()->format('Y-m-d');
    }

    public function getFilterEndDate(): string
    {
        $filters = $this->pageFilters ?? [];
        $endDate = $filters['end_date'] ?? Carbon::now()->endOfMonth();

        if ($endDate instanceof Carbon) {
            return $endDate->format('Y-m-d');
        } elseif (is_string($endDate)) {
            try {
                return Carbon::parse($endDate)->format('Y-m-d');
            } catch (\Exception $e) {
                return Carbon::now()->endOfMonth()->format('Y-m-d');
            }
        }

        return Carbon::now()->endOfMonth()->format('Y-m-d');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih periode untuk melihat laporan perubahan ekuitas')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->maxDate(fn ($get) => $get('end_date') ?? Carbon::now())
                            ->required()
                            ->live(),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now()->endOfMonth())
                            ->minDate(fn ($get) => $get('start_date'))
                            ->maxDate(Carbon::now())
                            ->required()
                            ->live(),
                    ])
                    ->columns(2),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Filter Periode Action
            Action::make('filter_period')
                ->label('Filter Periode')
                ->icon('heroicon-o-funnel')
                ->form([
                    Select::make('period')
                        ->label('Pilih Periode')
                        ->placeholder('Pilih salah satu opsi')
                        ->options([
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default(fn () => $this->getCurrentPeriod())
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
                    DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->default(fn () => $this->getFilterStartDate())
                        ->maxDate(fn (Get $get) => $get('end_date') ?: now())
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                    DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->default(fn () => $this->getFilterEndDate())
                        ->minDate(fn (Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Filter Periode Laporan')
                ->modalDescription('Pilih periode untuk melihat laporan perubahan ekuitas')
                ->action(function (array $data) {
                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'custom') {
                        if (! $startDate || ! $endDate) {
                            Notification::make()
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

                    // Page akan otomatis refresh karena pageFilters berubah

                    Notification::make()
                        ->title('Filter Diperbarui')
                        ->body('Periode laporan telah diperbarui.')
                        ->success()
                        ->send();
                }),
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Select::make('period')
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
                    DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->maxDate(fn (Get $get) => $get('end_date') ?: now())
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                    DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->minDate(fn (Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Export Laporan Perubahan Ekuitas')
                ->modalDescription('Pilih periode untuk export data laporan perubahan ekuitas')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'custom') {
                        if (! $startDate || ! $endDate) {
                            throw new \Exception('Tanggal mulai dan tanggal akhir harus diisi.');
                        }
                        $startDate = Carbon::parse($startDate)->format('Y-m-d');
                        $endDate = Carbon::parse($endDate)->format('Y-m-d');
                    } else {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    $fileName = 'Laporan_Perubahan_Ekuitas_'.Carbon::parse($startDate)->format('Y-m-d').'_to_'.Carbon::parse($endDate)->format('Y-m-d').'.xlsx';

                    return Excel::download(
                        new EquityStatementExport($cooperativeId, $startDate, $endDate),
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
        if ($start->isSameDay(Carbon::now()->startOfMonth()) && $end->isSameDay(Carbon::now()->endOfMonth())) {
            return 'this_month';
        }
        if ($start->isSameDay(Carbon::now()->startOfYear()) && $end->isSameDay(Carbon::now()->endOfYear())) {
            return 'this_year';
        }
        if ($start->isSameDay(Carbon::now()->subMonth()->startOfMonth()) && $end->isSameDay(Carbon::now()->subMonth()->endOfMonth())) {
            return 'last_month';
        }
        if ($start->isSameDay(Carbon::now()->subYear()->startOfYear()) && $end->isSameDay(Carbon::now()->subYear()->endOfYear())) {
            return 'last_year';
        }

        // If doesn't match any predefined period, return 'custom'
        return 'custom';
    }

    public function getEquityStatementData(): array
    {
        $cooperativeId = filament()->getTenant()?->id;
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        if (! $cooperativeId) {
            return $this->getEmptyEquityStatement($startDate, $endDate);
        }

        try {
            $service = new FinancialReportService;
            $equityStatement = $service->getEquityStatement($cooperativeId, $startDate, $endDate);

            // Get Income Statement untuk OCI dan SHU
            $incomeStatement = $service->getIncomeStatement($cooperativeId, $startDate, $endDate);

            // Enhance equity statement dengan breakdown detail
            return $this->enhanceEquityStatement($equityStatement, $incomeStatement, $cooperativeId, $startDate, $endDate);
        } catch (\Exception $e) {
            Log::error('Error getting equity statement: '.$e->getMessage(), [
                'cooperative_id' => $cooperativeId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->getEmptyEquityStatement($startDate, $endDate);
        }
    }

    protected function enhanceEquityStatement(array $equityStatement, array $incomeStatement, int $cooperativeId, string $startDate, string $endDate): array
    {
        // Group equity accounts by category
        $groupedAccounts = [
            'modal' => [], // Simpanan Pokok, Simpanan Wajib
            'shu' => [], // Sisa Hasil Usaha
            'cadangan' => [], // Cadangan Umum, Cadangan Resiko
            'hibah' => [], // Hibah
            'other' => [], // Lainnya (including OCI - 3107, Ekuitas Lainnya)
        ];

        $currentYearShu = null;

        foreach ($equityStatement['equity_accounts'] as $account) {
            $code = $account['account_code'];

            if ($account['is_current_year_shu'] ?? false) {
                $currentYearShu = $account;

                continue;
            }

            if (in_array($code, ['3101', '3102'])) {
                // Simpanan Pokok, Simpanan Wajib
                $groupedAccounts['modal'][] = $account;
            } elseif ($code === '3106') {
                // Sisa Hasil Usaha
                $groupedAccounts['shu'][] = $account;
            } elseif (in_array($code, ['3104', '3105'])) {
                // Cadangan
                $groupedAccounts['cadangan'][] = $account;
            } elseif ($code === '3103') {
                // Hibah
                $groupedAccounts['hibah'][] = $account;
            } else {
                // Other equity accounts (3107 - Ekuitas Lainnya/OCI, 3108 - Ikhtisar Hasil Usaha, etc.)
                $groupedAccounts['other'][] = $account;
            }
        }

        $groupedAccounts['shu'] = $this->mergeCurrentYearShuIntoShuAccount($groupedAccounts['shu'], $currentYearShu);

        // Get breakdown detail transactions
        $breakdown = $this->getBreakdownDetails($cooperativeId, $startDate, $endDate, $incomeStatement);

        return [
            'period_start' => $equityStatement['period_start'],
            'period_end' => $equityStatement['period_end'],
            'grouped_accounts' => $groupedAccounts,
            'breakdown' => $breakdown,
            'income_statement' => $incomeStatement,
            'total_beginning_equity' => $equityStatement['total_beginning_equity'],
            'total_additions' => $equityStatement['total_additions'],
            'total_reductions' => $equityStatement['total_reductions'],
            'total_ending_equity' => $equityStatement['total_ending_equity'],
            'total_changes' => $equityStatement['total_changes'],
        ];
    }

    /**
     * Kolom SHU di laporan ini menyajikan 3106 ditambah laba/rugi yang belum ditutup, jadi baris
     * SHU Tahun Berjalan dari service digabung ke baris 3106.
     *
     * @param  array<int, array<string, mixed>>  $shuAccounts
     * @param  array<string, mixed>|null  $currentYearShu
     * @return array<int, array<string, mixed>>
     */
    protected function mergeCurrentYearShuIntoShuAccount(array $shuAccounts, ?array $currentYearShu): array
    {
        if ($currentYearShu === null) {
            return $shuAccounts;
        }

        $merged = $shuAccounts[0] ?? [
            ...$currentYearShu,
            'account_code' => '3106',
            'account_name' => 'Sisa Hasil Usaha',
            'beginning_balance' => 0,
            'additions' => 0,
            'reductions' => 0,
            'ending_balance' => 0,
        ];

        foreach (['beginning_balance', 'additions', 'reductions', 'ending_balance'] as $field) {
            $merged[$field] = (float) $merged[$field] + (float) $currentYearShu[$field];
        }

        return [$merged, ...array_slice($shuAccounts, 1)];
    }

    protected function getBreakdownDetails(int $cooperativeId, string $startDate, string $endDate, array $incomeStatement): array
    {
        $startDateCarbon = Carbon::parse($startDate);
        $endDateCarbon = Carbon::parse($endDate);

        return [
            'sisa_hasil_usaha' => $incomeStatement['income_before_tax'] ?? 0, // SHU sebelum pajak (sesuai referensi Excel)
            'penghasilan_komprehensif_lain' => $incomeStatement['other_comprehensive_income'] ?? 0, // OCI
            'pembagian_shu' => $this->getShuDistribution($cooperativeId, $startDateCarbon, $endDateCarbon), // Alokasi SHU ke cadangan
            'penerimaan_hibah' => $this->getHibahReceived($cooperativeId, $startDateCarbon, $endDateCarbon),
            'penambahan_modal_pokok' => $this->getModalAddition($cooperativeId, $startDateCarbon, $endDateCarbon, '3101'),
            'penambahan_modal_wajib' => $this->getModalAddition($cooperativeId, $startDateCarbon, $endDateCarbon, '3102'),
            'pengurangan_modal_pokok' => $this->getModalReduction($cooperativeId, $startDateCarbon, $endDateCarbon, '3101'),
            'pengurangan_modal_wajib' => $this->getModalReduction($cooperativeId, $startDateCarbon, $endDateCarbon, '3102'),
        ];
    }

    protected function getShuDistribution(int $cooperativeId, Carbon $startDate, Carbon $endDate): float
    {
        // Get SHU periods yang dihitung dalam periode
        $periods = ShuPeriod::where('cooperative_id', $cooperativeId)
            ->whereBetween('calculated_at', [$startDate, $endDate])
            ->where('status', '!=', 'draft')
            ->get();

        $totalAllocated = 0;
        foreach ($periods as $period) {
            // Get allocations to cadangan (3104, 3105)
            $allocations = $period->allocations()
                ->whereHas('allocationType', function ($q) {
                    $q->whereIn('code', ['cadangan_umum', 'cadangan_resiko']);
                })
                ->get();

            $totalAllocated += $allocations->sum('amount');
        }

        return $totalAllocated;
    }

    protected function getHibahReceived(int $cooperativeId, Carbon $startDate, Carbon $endDate): float
    {
        // Get transactions to Hibah account (3103) in period
        $hibahAccount = ChartOfAccount::where('code', '3103')->first();
        if (! $hibahAccount) {
            return 0;
        }

        // Get period transactions directly
        $periodBalance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $startDate, $endDate) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->whereBetween('journal_date', [$startDate, $endDate]);
        })
            ->where('chart_of_account_id', $hibahAccount->id)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        // For equity accounts, credit = addition
        return (float) ($periodBalance->total_credit ?? 0);
    }

    protected function getModalAddition(int $cooperativeId, Carbon $startDate, Carbon $endDate, string $accountCode): float
    {
        $account = ChartOfAccount::where('code', $accountCode)->first();
        if (! $account) {
            return 0;
        }

        // Get period transactions directly
        $periodBalance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $startDate, $endDate) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->whereBetween('journal_date', [$startDate, $endDate]);
        })
            ->where('chart_of_account_id', $account->id)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        // For equity accounts, credit = addition
        return (float) ($periodBalance->total_credit ?? 0);
    }

    protected function getModalReduction(int $cooperativeId, Carbon $startDate, Carbon $endDate, string $accountCode): float
    {
        $account = ChartOfAccount::where('code', $accountCode)->first();
        if (! $account) {
            return 0;
        }

        // Get period transactions directly
        $periodBalance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $startDate, $endDate) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->whereBetween('journal_date', [$startDate, $endDate]);
        })
            ->where('chart_of_account_id', $account->id)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        // For equity accounts, debit = reduction
        return (float) ($periodBalance->total_debit ?? 0);
    }

    protected function getEmptyEquityStatement(string $startDate, string $endDate): array
    {
        return [
            'period_start' => $startDate,
            'period_end' => $endDate,
            'grouped_accounts' => [
                'modal' => [],
                'shu' => [],
                'cadangan' => [],
                'hibah' => [],
                'other' => [],
            ],
            'breakdown' => [
                'sisa_hasil_usaha' => 0,
                'penghasilan_komprehensif_lain' => 0,
                'pembagian_shu' => 0,
                'penerimaan_hibah' => 0,
                'penambahan_modal_pokok' => 0,
                'penambahan_modal_wajib' => 0,
                'pengurangan_modal_pokok' => 0,
                'pengurangan_modal_wajib' => 0,
            ],
            'income_statement' => [],
            'total_beginning_equity' => 0,
            'total_additions' => 0,
            'total_reductions' => 0,
            'total_ending_equity' => 0,
            'total_changes' => 0,
        ];
    }
}
