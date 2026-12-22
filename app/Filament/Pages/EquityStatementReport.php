<?php

namespace App\Filament\Pages;

use App\Exports\EquityStatementExport;
use App\Filament\Concerns\HasHubPageBreadcrumb;
use App\Models\ShuPeriod;
use App\Services\FinancialReportService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class EquityStatementReport extends Page
{
    use HasHubPageBreadcrumb;
    use HasPageShield;

    /** Kolom laporan, berurutan dari kiri ke kanan. */
    public const COLUMNS = [
        'simpanan_pokok' => 'Simpanan Pokok',
        'simpanan_wajib' => 'Simpanan Wajib',
        'shu' => 'Sisa Hasil Usaha',
        'cadangan' => 'Cadangan',
        'hibah' => 'Hibah',
        'oci' => 'Penghasilan Komprehensif Lain',
    ];

    protected string $view = 'filament.pages.equity-statement-report';

    protected static ?string $slug = 'equity-statement-report';

    protected static ?string $title = 'Laporan Perubahan Ekuitas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Laporan Perubahan Ekuitas';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 6;

    protected ?string $heading = 'Laporan Perubahan Ekuitas';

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Laporan Perubahan Ekuitas')
                ->modalDescription(fn (): string => 'Periode '.Carbon::parse($this->getFilterStartDate())->format('d/m/Y').' sampai '.Carbon::parse($this->getFilterEndDate())->format('d/m/Y').', sesuai pilihan di halaman ini.')
                ->modalSubmitActionLabel('Unduh')
                ->action(function () {
                    $startDate = $this->getFilterStartDate();
                    $endDate = $this->getFilterEndDate();

                    return Excel::download(
                        new EquityStatementExport(filament()->getTenant()?->id, $startDate, $endDate),
                        'Laporan_Perubahan_Ekuitas_'.$startDate.'_to_'.$endDate.'.xlsx'
                    );
                }),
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

    /** Nol ditulis "-", nilai negatif dalam kurung. */
    public function formatAmount(?float $amount): string
    {
        if ($amount === null || abs($amount) < 0.5) {
            return '-';
        }

        $text = number_format(abs($amount), 0, ',', '.');

        return $amount < 0 ? "({$text})" : $text;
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
            'matrix' => $this->buildMatrix($groupedAccounts, $breakdown, $incomeStatement, $equityStatement['period_start'], $equityStatement['period_end']),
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

    /**
     * Susunan tabel: saldo awal, mutasi yang dapat dijelaskan, "mutasi lainnya" sebagai selisih
     * jurnal langsung (misalnya saldo awal migrasi), lalu saldo akhir. Dengan begitu saldo akhir
     * selalu sama dengan saldo ekuitas di Laporan Posisi Keuangan.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $grouped
     * @param  array<string, float>  $breakdown
     * @param  array<string, mixed>  $incomeStatement
     * @return array{rows: list<array<string, mixed>>, has_data: bool}
     */
    public function buildMatrix(array $grouped, array $breakdown, array $incomeStatement, string $periodStart, string $periodEnd): array
    {
        $accountsOf = fn (string $group, ?array $codes = null): array => collect($grouped[$group] ?? [])
            ->when($codes !== null, fn ($rows) => $rows->whereIn('account_code', $codes))
            ->all();
        $balance = fn (array $accounts, string $field): float => (float) collect($accounts)->sum(fn (array $account): float => (float) ($account[$field] ?? 0));

        $sources = [
            'simpanan_pokok' => $accountsOf('modal', ['3101']),
            'simpanan_wajib' => $accountsOf('modal', ['3102']),
            'shu' => $accountsOf('shu'),
            'cadangan' => $accountsOf('cadangan'),
            'hibah' => $accountsOf('hibah'),
            'oci' => $accountsOf('other'),
        ];

        $zero = array_fill_keys(array_keys(self::COLUMNS), 0.0);
        $beginning = $ending = $zero;

        foreach ($sources as $column => $accounts) {
            $beginning[$column] = $balance($accounts, 'beginning_balance');
            $ending[$column] = $balance($accounts, 'ending_balance');
        }

        $beforeTax = (float) ($breakdown['sisa_hasil_usaha'] ?? 0);
        $tax = (float) ($incomeStatement['income_before_tax'] ?? 0) - (float) ($incomeStatement['net_income'] ?? 0);
        $distribution = (float) ($breakdown['pembagian_shu'] ?? 0);

        $movements = [
            ['label' => 'Sisa hasil usaha sebelum pajak', 'always' => true, 'cells' => ['shu' => $beforeTax]],
            ['label' => 'Pajak penghasilan', 'cells' => ['shu' => -$tax]],
            ['label' => 'Penghasilan komprehensif lain', 'cells' => ['oci' => (float) ($breakdown['penghasilan_komprehensif_lain'] ?? 0)]],
            ['label' => 'Pembagian sisa hasil usaha ke cadangan', 'cells' => ['shu' => -$distribution, 'cadangan' => $distribution]],
            ['label' => 'Penerimaan hibah', 'cells' => ['hibah' => (float) ($breakdown['penerimaan_hibah'] ?? 0)]],
            ['label' => 'Penambahan simpanan pokok', 'cells' => ['simpanan_pokok' => (float) ($breakdown['penambahan_modal_pokok'] ?? 0)]],
            ['label' => 'Penambahan simpanan wajib', 'cells' => ['simpanan_wajib' => (float) ($breakdown['penambahan_modal_wajib'] ?? 0)]],
            ['label' => 'Pengurangan simpanan pokok', 'cells' => ['simpanan_pokok' => -(float) ($breakdown['pengurangan_modal_pokok'] ?? 0)]],
            ['label' => 'Pengurangan simpanan wajib', 'cells' => ['simpanan_wajib' => -(float) ($breakdown['pengurangan_modal_wajib'] ?? 0)]],
        ];

        $explained = $zero;

        foreach ($movements as $movement) {
            foreach ($movement['cells'] as $column => $amount) {
                $explained[$column] += $amount;
            }
        }

        $other = [];

        foreach (array_keys(self::COLUMNS) as $column) {
            $other[$column] = round($ending[$column] - $beginning[$column] - $explained[$column], 2);
        }

        $movements[] = ['label' => 'Mutasi lainnya (jurnal langsung, saldo awal migrasi)', 'cells' => $other];

        $row = fn (string $type, string $label, array $cells): array => [
            'type' => $type,
            'label' => $label,
            'cells' => array_replace($zero, $cells),
            'total' => (float) array_sum(array_replace($zero, $cells)),
        ];

        $date = fn (string $value): string => Carbon::parse($value)->locale('id')->translatedFormat('j F Y');

        $rows = [$row('beginning', 'Saldo '.$date(Carbon::parse($periodStart)->subDay()->format('Y-m-d')), $beginning)];
        $rows[] = ['type' => 'section', 'label' => 'Perubahan selama periode:'];
        $hasMovement = false;

        foreach ($movements as $movement) {
            $cells = array_replace($zero, $movement['cells']);
            $isEmpty = collect($cells)->every(fn (float $amount): bool => abs($amount) < 0.5);

            if ($isEmpty && ! ($movement['always'] ?? false)) {
                continue;
            }

            $hasMovement = $hasMovement || ! $isEmpty;
            $rows[] = $row('item', $movement['label'], $cells);
        }

        $rows[] = $row('ending', 'Saldo '.$date($periodEnd), $ending);

        $hasBalance = collect($beginning)->merge($ending)->contains(fn (float $amount): bool => abs($amount) >= 0.5);

        return ['rows' => $rows, 'has_data' => $hasBalance || $hasMovement];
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
        // Akun ekuitas: kredit = penambahan
        return (new FinancialReportService)->getAccountMovementByCode($cooperativeId, '3103', $startDate, $endDate)['credit'];
    }

    protected function getModalAddition(int $cooperativeId, Carbon $startDate, Carbon $endDate, string $accountCode): float
    {
        return (new FinancialReportService)->getAccountMovementByCode($cooperativeId, $accountCode, $startDate, $endDate)['credit'];
    }

    protected function getModalReduction(int $cooperativeId, Carbon $startDate, Carbon $endDate, string $accountCode): float
    {
        // Akun ekuitas: debit = pengurangan
        return (new FinancialReportService)->getAccountMovementByCode($cooperativeId, $accountCode, $startDate, $endDate)['debit'];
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
            'matrix' => ['rows' => [], 'has_data' => false],
            'total_beginning_equity' => 0,
            'total_additions' => 0,
            'total_reductions' => 0,
            'total_ending_equity' => 0,
            'total_changes' => 0,
        ];
    }
}
