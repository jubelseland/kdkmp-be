<?php

namespace App\Filament\Pages;

use App\Exports\BalanceSheetExport;
use App\Filament\Concerns\HasHubPageBreadcrumb;
use App\Services\FinancialReportService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class BalanceSheetReport extends Page
{
    use HasHubPageBreadcrumb;
    use HasPageShield;

    protected string $view = 'filament.pages.balance-sheet-report';

    protected static ?string $slug = 'balance-sheet-report';

    protected static ?string $title = 'Laporan Posisi Keuangan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Laporan Posisi Keuangan';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 7;

    protected ?string $heading = 'Laporan Posisi Keuangan';

    /** Tanggal laporan (Y-m-d); bawaannya hari ini. */
    public ?string $reportDate = null;

    /** Tampilkan kolom pembanding dengan tanggal lain. */
    public bool $compare = false;

    /** Tanggal pembanding (Y-m-d); bawaannya tanggal yang sama tahun lalu. */
    public ?string $compareDate = null;

    /** Tampilkan juga akun dan bagian yang saldonya nol. */
    public bool $showZero = false;

    public function mount(): void
    {
        $this->reportDate = Carbon::now()->format('Y-m-d');
        $this->resetCompareDate();
    }

    public function updatedReportDate(): void
    {
        $this->resetCompareDate();
    }

    protected function resetCompareDate(): void
    {
        $this->compareDate = Carbon::parse($this->getFilterReportDate())->subYearNoOverflow()->format('Y-m-d');
    }

    /** Tanggal pembanding yang dipakai, atau null bila pembanding mati. */
    public function getComparisonDate(): ?string
    {
        if (! $this->compare) {
            return null;
        }

        try {
            return filled($this->compareDate) ? Carbon::parse($this->compareDate)->format('Y-m-d') : null;
        } catch (\Exception) {
            return null;
        }
    }

    public function getSubheading(): ?string
    {
        return 'Per tanggal '.Carbon::parse($this->getFilterReportDate())->format('d/m/Y');
    }

    public function getFilterReportDate(): string
    {
        try {
            return filled($this->reportDate) ? Carbon::parse($this->reportDate)->format('Y-m-d') : Carbon::now()->format('Y-m-d');
        } catch (\Exception) {
            return Carbon::now()->format('Y-m-d');
        }
    }

    /** @return array<string, string> tombol cepat pemilih tanggal */
    public function getQuickDates(): array
    {
        return [
            'Hari ini' => Carbon::now()->format('Y-m-d'),
            'Akhir bulan lalu' => Carbon::now()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
            'Akhir '.Carbon::now()->subYear()->year => Carbon::now()->subYear()->endOfYear()->format('Y-m-d'),
        ];
    }

    public function setReportDate(string $date): void
    {
        $this->reportDate = Carbon::parse($date)->format('Y-m-d');
        $this->resetCompareDate();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Laporan Posisi Keuangan')
                ->modalDescription(fn (): string => 'Laporan per '.Carbon::parse($this->getFilterReportDate())->format('d/m/Y').($this->getComparisonDate() ? ', dibandingkan dengan '.Carbon::parse($this->getComparisonDate())->format('d/m/Y') : '').', sesuai pilihan di halaman ini.')
                ->modalSubmitActionLabel('Unduh')
                ->action(function () {
                    $reportDate = $this->getFilterReportDate();

                    return Excel::download(
                        new BalanceSheetExport(filament()->getTenant()?->id, $reportDate, $this->getComparisonDate()),
                        'Laporan_Posisi_Keuangan_'.$reportDate.'.xlsx'
                    );
                }),
        ];
    }

    /** Rincian Buku Besar sebuah akun dari awal tahun sampai tanggal laporan. */
    public function ledgerAction(): Action
    {
        return Action::make('ledger')
            ->modalHeading(fn (array $arguments): string => 'Buku Besar - '.($arguments['code'] ?? ''))
            ->modalWidth('6xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(function (array $arguments): View {
                $asOf = Carbon::parse($this->getFilterReportDate());

                return view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                    'accountCode' => (string) ($arguments['code'] ?? ''),
                    'startDate' => $asOf->copy()->startOfYear()->format('Y-m-d'),
                    'endDate' => $asOf->format('Y-m-d'),
                ]);
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function getBalanceSheetData(?string $date = null): array
    {
        $cooperativeId = Filament::getTenant()?->id;
        $reportDate = $date ?? $this->getFilterReportDate();

        if (! $cooperativeId) {
            return $this->getEmptyBalanceSheet($reportDate);
        }

        try {
            return (new FinancialReportService)->getBalanceSheet($cooperativeId, $reportDate);
        } catch (\Exception $e) {
            Log::error('Error getting balance sheet: '.$e->getMessage(), [
                'cooperative_id' => $cooperativeId,
                'report_date' => $reportDate,
            ]);

            return $this->getEmptyBalanceSheet($reportDate);
        }
    }

    /**
     * Susunan laporan siap tampil: tiap bagian berisi kelompok, tiap kelompok berisi baris akun.
     * Bila data pembanding diberikan, tiap baris dan total membawa nilai pembandingnya.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $other
     * @return list<array{title: string, groups: list<array<string, mixed>>, total_label: string, total: float, compare_total: ?float}>
     */
    public function buildSections(array $data, ?array $other = null): array
    {
        $pick = fn (?array $source, string $block, string $key): array => $source[$block][$key] ?? [];
        $num = fn (?array $source, string $block, string $key): ?float => $source === null ? null : (float) ($source[$block][$key] ?? 0);

        $group = fn (?string $label, string $block, string $list, string $total, string $deduction = 'Akumulasi'): array => $this->group(
            $label,
            $pick($data, $block, $list),
            (float) ($data[$block][$total] ?? 0),
            $deduction,
            $other === null ? null : $pick($other, $block, $list),
            $num($other, $block, $total),
        );

        return [
            [
                'title' => 'Aset',
                'groups' => [
                    $group('Aset Lancar', 'assets', 'current_assets', 'total_current_assets'),
                    $group('Aset Tetap', 'assets', 'fixed_assets', 'total_fixed_assets', 'Akumulasi Penyusutan'),
                    $group('Aset Tak Berwujud', 'assets', 'intangible_assets', 'total_intangible_assets', 'Akumulasi Amortisasi'),
                ],
                'total_label' => 'Total Aset',
                'total' => (float) ($data['assets']['total_assets'] ?? 0),
                'compare_total' => $num($other, 'assets', 'total_assets'),
            ],
            [
                'title' => 'Kewajiban',
                'groups' => [
                    $group('Kewajiban Jangka Pendek', 'liabilities', 'current_liabilities', 'total_current_liabilities'),
                    $group('Kewajiban Jangka Panjang', 'liabilities', 'long_term_liabilities', 'total_long_term_liabilities'),
                ],
                'total_label' => 'Total Kewajiban',
                'total' => (float) ($data['liabilities']['total_liabilities'] ?? 0),
                'compare_total' => $num($other, 'liabilities', 'total_liabilities'),
            ],
            [
                'title' => 'Ekuitas',
                'groups' => [
                    $group(null, 'equity', 'equity_accounts', 'total_equity'),
                ],
                'total_label' => 'Total Ekuitas',
                'total' => (float) ($data['equity']['total_equity'] ?? 0),
                'compare_total' => $num($other, 'equity', 'total_equity'),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     * @param  array<int, array<string, mixed>>|null  $compareAccounts
     * @return array{label: ?string, rows: list<array<string, mixed>>, total: float, compare_total: ?float}
     */
    protected function group(?string $label, array $accounts, float $total, string $deductionLabel, ?array $compareAccounts, ?float $compareTotal): array
    {
        $normalize = fn (array $account): array => [
            'code' => filled($account['account_code'] ?? null) ? (string) $account['account_code'] : null,
            'name' => (string) $account['account_name'],
            'amount' => (float) ($account['net_amount'] ?? $account['amount'] ?? 0),
            'deduction' => (float) ($account['depreciation_amount'] ?? 0),
            'deduction_code' => $account['depreciation_account']['account_code'] ?? null,
        ];

        $merged = [];

        foreach ($accounts as $account) {
            $item = $normalize($account);
            $merged[$item['code'] ?? $item['name']] = ['current' => $item, 'other' => null];
        }

        foreach ($compareAccounts ?? [] as $account) {
            $item = $normalize($account);
            $key = $item['code'] ?? $item['name'];
            $merged[$key] = ['current' => $merged[$key]['current'] ?? null, 'other' => $item];
        }

        uasort($merged, fn (array $a, array $b): int => strcmp(($a['current']['code'] ?? $a['other']['code'] ?? '~'), ($b['current']['code'] ?? $b['other']['code'] ?? '~')));

        $rows = [];

        foreach ($merged as $pair) {
            $current = $pair['current'];
            $other = $pair['other'];
            $base = $current ?? $other;
            $amount = $current['amount'] ?? 0.0;
            $compare = $compareAccounts === null ? null : ($other['amount'] ?? 0.0);
            $deduction = $current['deduction'] ?? 0.0;
            $compareDeduction = $other['deduction'] ?? 0.0;
            $isEmpty = abs($amount) < 0.01 && abs((float) $compare) < 0.01 && $deduction < 0.01 && $compareDeduction < 0.01;

            if ($isEmpty && ! $this->showZero) {
                continue;
            }

            $deductionCode = $current['deduction_code'] ?? $other['deduction_code'] ?? null;

            $rows[] = [
                'code' => $base['code'],
                'name' => $base['name'],
                'amount' => $amount,
                'compare' => $compare,
                'deduction' => $deduction > 0.009 ? $deduction : null,
                'compare_deduction' => $compareDeduction > 0.009 ? $compareDeduction : null,
                'deduction_label' => 'Dikurangi: '.$deductionLabel.($deductionCode ? ' ('.$deductionCode.')' : ''),
            ];
        }

        return ['label' => $label, 'rows' => $rows, 'total' => $total, 'compare_total' => $compareTotal];
    }

    public function formatDelta(float $amount): string
    {
        return abs($amount) < 0.01 ? '-' : ($amount > 0 ? '+' : '').$this->formatAmount($amount);
    }

    public function formatAmount(float $amount): string
    {
        if (abs($amount) < 0.01) {
            return '-';
        }

        return ($amount < 0 ? '-' : '').number_format(abs($amount), 0, ',', '.');
    }

    /**
     * @return array<string, mixed>
     */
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
