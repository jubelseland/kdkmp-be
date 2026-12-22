<?php

namespace App\Filament\Pages;

use App\Exports\IncomeStatementExport;
use App\Filament\Concerns\HasHubPageBreadcrumb;
use App\Services\FinancialReportService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class IncomeStatementReport extends Page
{
    use HasHubPageBreadcrumb;
    use HasPageShield;

    /** Kategori akun yang membentuk laporan hasil usaha. */
    public const REPORT_CATEGORIES = [
        'Pendapatan Operasional',
        'Pendapatan Non Operasional',
        'Harga Pokok Penjualan',
        'Beban Operasional',
        'Beban Non Operasional',
        'Beban Perkoperasian',
        'Beban Lain-lain',
        'Pendapatan',
        'HPP',
        'Beban',
    ];

    protected string $view = 'filament.pages.income-statement-report';

    protected static ?string $slug = 'income-statement-reports';

    protected static ?string $title = 'Laporan Perhitungan Hasil Usaha';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Laporan PHU';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 5;

    protected ?string $heading = 'Laporan Perhitungan Hasil Usaha';

    /** Awal periode (Y-m-d); bawaannya awal tahun ini. */
    public ?string $startDate = null;

    /** Akhir periode (Y-m-d); bawaannya akhir tahun ini. */
    public ?string $endDate = null;

    public function mount(): void
    {
        $this->startDate = Carbon::now()->startOfYear()->format('Y-m-d');
        $this->endDate = Carbon::now()->endOfYear()->format('Y-m-d');
    }

    public function getSubheading(): ?string
    {
        return 'Periode '.Carbon::parse($this->getFilterStartDate())->format('d/m/Y').' - '.Carbon::parse($this->getFilterEndDate())->format('d/m/Y');
    }

    public function getFilterStartDate(): string
    {
        return $this->parseDate($this->startDate, Carbon::now()->startOfYear());
    }

    public function getFilterEndDate(): string
    {
        return $this->parseDate($this->endDate, Carbon::now()->endOfYear());
    }

    protected function parseDate(?string $value, Carbon $default): string
    {
        try {
            return filled($value) ? Carbon::parse($value)->format('Y-m-d') : $default->format('Y-m-d');
        } catch (\Exception) {
            return $default->format('Y-m-d');
        }
    }

    /** @return array<string, string> kunci periode cepat dan labelnya */
    public function getQuickPeriods(): array
    {
        return [
            'this_year' => 'Tahun ini',
            'last_year' => 'Tahun lalu ('.Carbon::now()->subYear()->year.')',
            'this_month' => 'Bulan ini',
            'last_month' => 'Bulan lalu',
        ];
    }

    public function setPeriod(string $period): void
    {
        $range = $this->getDateRangeFromPeriod($period);
        $this->startDate = $range['start'];
        $this->endDate = $range['end'];
    }

    public function setYear(int $year): void
    {
        $this->startDate = Carbon::create($year)->startOfYear()->format('Y-m-d');
        $this->endDate = Carbon::create($year)->endOfYear()->format('Y-m-d');
    }

    /**
     * Tahun yang punya jurnal pendapatan atau beban terposting, untuk petunjuk saat periode kosong.
     *
     * @return list<int>
     */
    public function getYearsWithActivity(): array
    {
        $cooperativeId = filament()->getTenant()?->id;

        if (! $cooperativeId) {
            return [];
        }

        return DB::table('journal_entry_details as d')
            ->join('journal_entries as j', 'j.id', '=', 'd.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'd.chart_of_account_id')
            ->where('j.cooperative_id', $cooperativeId)
            ->where('j.status', 'posted')
            ->where('j.journal_type', '!=', 'closing')
            ->whereNull('j.deleted_at')
            ->whereIn('a.category', self::REPORT_CATEGORIES)
            ->selectRaw('YEAR(j.journal_date) as activity_year')
            ->distinct()
            ->orderByDesc('activity_year')
            ->pluck('activity_year')
            ->map(fn ($year): int => (int) $year)
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Laporan PHU')
                ->modalDescription(fn (): string => 'Periode '.Carbon::parse($this->getFilterStartDate())->format('d/m/Y').' sampai '.Carbon::parse($this->getFilterEndDate())->format('d/m/Y').', sesuai pilihan di halaman ini.')
                ->modalSubmitActionLabel('Unduh')
                ->action(function () {
                    $startDate = $this->getFilterStartDate();
                    $endDate = $this->getFilterEndDate();

                    return Excel::download(
                        new IncomeStatementExport(filament()->getTenant()?->id, $startDate, $endDate),
                        'Laporan_PHU_'.$startDate.'_to_'.$endDate.'.xlsx'
                    );
                }),
        ];
    }

    /** Rincian Buku Besar sebuah akun selama periode laporan. */
    public function ledgerAction(): Action
    {
        return Action::make('ledger')
            ->modalHeading(fn (array $arguments): string => 'Buku Besar - '.($arguments['code'] ?? ''))
            ->modalWidth('6xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (array $arguments): View => view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                'accountCode' => (string) ($arguments['code'] ?? ''),
                'startDate' => $this->getFilterStartDate(),
                'endDate' => $this->getFilterEndDate(),
            ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function getIncomeStatementData(): array
    {
        $cooperativeId = filament()->getTenant()?->id;
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        if (! $cooperativeId) {
            return $this->getEmptyIncomeStatement($startDate, $endDate);
        }

        try {
            return (new FinancialReportService)->getIncomeStatement($cooperativeId, $startDate, $endDate);
        } catch (\Exception $e) {
            Log::error('Error getting income statement: '.$e->getMessage(), [
                'cooperative_id' => $cooperativeId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            return $this->getEmptyIncomeStatement($startDate, $endDate);
        }
    }

    /**
     * @return array<string, mixed>
     */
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
            'tax_source' => 'estimated',
            'tax_expense_booked' => 0.0,
            'tax_label' => 'Estimasi pajak',
            'net_income' => 0,
            'other_comprehensive_income' => 0,
            'comprehensive_income' => 0,
            'shu' => 0,
        ];
    }

    /**
     * @return array{start: string, end: string}
     */
    protected function getDateRangeFromPeriod(string $period): array
    {
        return match ($period) {
            'this_year' => [
                'start' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => Carbon::now()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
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
}
