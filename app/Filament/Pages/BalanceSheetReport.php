<?php

namespace App\Filament\Pages;

use App\Exports\BalanceSheetExport;
use App\Services\FinancialReportService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class BalanceSheetReport extends Page
{
    use HasFiltersForm, HasPageShield;

    protected string $view = 'filament.pages.balance-sheet-report';

    public array $pageFilters = [];

    protected static ?string $slug = 'balance-sheet-report';

    protected static ?string $title = 'Laporan Posisi Keuangan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Laporan Posisi Keuangan';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 7;

    protected ?string $heading = 'Laporan Posisi Keuangan';

    public function mount(): void
    {
        // Initialize pageFilters dengan default hari ini jika belum ada
        if (empty($this->pageFilters)) {
            $this->pageFilters = [
                'report_date' => Carbon::now()->format('Y-m-d'),
            ];
        }
    }

    public function getSubheading(): ?string
    {
        $reportDate = $this->getFilterReportDate();
        $dateFormatted = Carbon::parse($reportDate)->format('d/m/Y');

        return "Per Tanggal: {$dateFormatted}";
    }

    public function getFilterReportDate(): string
    {
        $filters = $this->pageFilters ?? [];
        $reportDate = $filters['report_date'] ?? Carbon::now();

        if ($reportDate instanceof Carbon) {
            return $reportDate->format('Y-m-d');
        } elseif (is_string($reportDate)) {
            try {
                return Carbon::parse($reportDate)->format('Y-m-d');
            } catch (\Exception $e) {
                return Carbon::now()->format('Y-m-d');
            }
        }

        return Carbon::now()->format('Y-m-d');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih tanggal untuk melihat laporan posisi keuangan')
                    ->schema([
                        DatePicker::make('report_date')
                            ->label('Tanggal Laporan')
                            ->default(Carbon::now())
                            ->maxDate(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state) {
                                $this->pageFilters['report_date'] = $state instanceof Carbon
                                    ? $state->format('Y-m-d')
                                    : Carbon::parse($state)->format('Y-m-d');
                                $this->dispatch('$refresh');
                            }),
                    ])
                    ->columns(1),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Filter Tanggal Action
            Action::make('filter_date')
                ->label('Filter Tanggal')
                ->icon('heroicon-o-funnel')
                ->form([
                    Select::make('period')
                        ->label('Pilih Periode')
                        ->placeholder('Pilih salah satu opsi')
                        ->options([
                            'today' => 'Hari Ini',
                            'end_of_month' => 'Akhir Bulan Ini',
                            'end_of_year' => 'Akhir Tahun Ini',
                            'last_month_end' => 'Akhir Bulan Lalu',
                            'last_year_end' => 'Akhir Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default(fn () => $this->getCurrentPeriod())
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('report_date', null);
                            } else {
                                // Set default date from current filter
                                $set('report_date', $this->getFilterReportDate());
                            }
                        }),
                    DatePicker::make('report_date')
                        ->label('Tanggal Laporan')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->default(fn () => $this->getFilterReportDate())
                        ->maxDate(now())
                        ->visible(fn ($get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn ($get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Filter Tanggal Laporan')
                ->modalDescription('Pilih tanggal untuk melihat laporan posisi keuangan')
                ->action(function (array $data) {
                    $period = $data['period'] ?? 'today';
                    $reportDate = $data['report_date'] ?? null;

                    if ($period === 'custom') {
                        if (! $reportDate) {
                            Notification::make()
                                ->title('Error')
                                ->body('Tanggal laporan harus diisi.')
                                ->danger()
                                ->send();

                            return;
                        }
                        $this->pageFilters['report_date'] = Carbon::parse($reportDate)->format('Y-m-d');
                    } else {
                        $date = $this->getDateFromPeriod($period);
                        $this->pageFilters['report_date'] = $date->format('Y-m-d');
                    }

                    // Force page refresh to update the view
                    $this->dispatch('$refresh');

                    Notification::make()
                        ->title('Filter Diperbarui')
                        ->body('Tanggal laporan telah diperbarui.')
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
                            'today' => 'Hari Ini',
                            'end_of_month' => 'Akhir Bulan Ini',
                            'end_of_year' => 'Akhir Tahun Ini',
                            'last_month_end' => 'Akhir Bulan Lalu',
                            'last_year_end' => 'Akhir Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default('today')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('report_date', null);
                            }
                        }),
                    DatePicker::make('report_date')
                        ->label('Tanggal Laporan')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->maxDate(now())
                        ->visible(fn ($get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn ($get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Export Laporan Posisi Keuangan')
                ->modalDescription('Pilih tanggal untuk export data laporan posisi keuangan')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    $period = $data['period'] ?? 'today';
                    $reportDate = $data['report_date'] ?? null;

                    if ($period === 'custom') {
                        if (! $reportDate) {
                            throw new \Exception('Tanggal laporan harus diisi.');
                        }
                        $reportDate = Carbon::parse($reportDate)->format('Y-m-d');
                    } else {
                        $date = $this->getDateFromPeriod($period);
                        $reportDate = $date->format('Y-m-d');
                    }

                    $fileName = 'Laporan_Posisi_Keuangan_'.Carbon::parse($reportDate)->format('Y-m-d').'.xlsx';

                    return Excel::download(
                        new BalanceSheetExport($cooperativeId, $reportDate),
                        $fileName
                    );
                }),
        ];
    }

    protected function getDateFromPeriod(string $period): Carbon
    {
        return match ($period) {
            'today' => Carbon::now(),
            'end_of_month' => Carbon::now()->endOfMonth(),
            'end_of_year' => Carbon::now()->endOfYear(),
            'last_month_end' => Carbon::now()->subMonth()->endOfMonth(),
            'last_year_end' => Carbon::now()->subYear()->endOfYear(),
            default => Carbon::now(),
        };
    }

    protected function getCurrentPeriod(): string
    {
        $reportDate = $this->getFilterReportDate();
        $date = Carbon::parse($reportDate);

        // Check if matches predefined periods
        if ($date->isSameDay(Carbon::now())) {
            return 'today';
        }
        if ($date->isSameDay(Carbon::now()->endOfMonth())) {
            return 'end_of_month';
        }
        if ($date->isSameDay(Carbon::now()->endOfYear())) {
            return 'end_of_year';
        }
        if ($date->isSameDay(Carbon::now()->subMonth()->endOfMonth())) {
            return 'last_month_end';
        }
        if ($date->isSameDay(Carbon::now()->subYear()->endOfYear())) {
            return 'last_year_end';
        }

        // If doesn't match any predefined period, return 'custom'
        return 'custom';
    }

    public function getBalanceSheetData(): array
    {
        $cooperativeId = Filament::getTenant()?->id;
        $reportDate = $this->getFilterReportDate();

        if (! $cooperativeId) {
            return $this->getEmptyBalanceSheet($reportDate);
        }

        try {
            $service = new FinancialReportService;

            return $service->getBalanceSheet($cooperativeId, $reportDate);
        } catch (\Exception $e) {
            Log::error('Error getting balance sheet: '.$e->getMessage(), [
                'cooperative_id' => $cooperativeId,
                'report_date' => $reportDate,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->getEmptyBalanceSheet($reportDate);
        }
    }

    protected function getEmptyBalanceSheet(string $reportDate): array
    {
        return [
            'date' => $reportDate,
            'assets' => [
                'current_assets' => [],
                'total_current_assets' => 0,
                'fixed_assets' => [],
                'total_fixed_assets' => 0,
                'intangible_assets' => [],
                'total_intangible_assets' => 0,
                'total_assets' => 0,
            ],
            'liabilities' => [
                'current_liabilities' => [],
                'total_current_liabilities' => 0,
                'long_term_liabilities' => [],
                'total_long_term_liabilities' => 0,
                'total_liabilities' => 0,
            ],
            'equity' => [
                'equity_accounts' => [],
                'total_equity' => 0,
            ],
            'total_liabilities_and_equity' => 0,
            'is_balanced' => true,
        ];
    }
}
