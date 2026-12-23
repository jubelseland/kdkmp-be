<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\FixedAsset;
use App\Models\JournalEntryDetail;
use App\Support\AccountCodes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk generate laporan keuangan koperasi
 * Sesuai dengan standar akuntansi koperasi Indonesia
 */
class FinancialReportService
{
    /**
     * Nama baris ekuitas untuk laba/rugi yang belum ditutup ke akun SHU (3106).
     */
    public const CURRENT_YEAR_SHU_LABEL = 'SHU Tahun Berjalan';

    /**
     * COA yang dipakai untuk laporan suatu koperasi: global + milik koperasi tersebut.
     */
    protected function chartOfAccountsForCooperative(int $cooperativeId): Builder
    {
        return ChartOfAccount::query()->forCooperative($cooperativeId);
    }

    /**
     * Get Trial Balance (Neraca Saldo)
     *
     * @param  string|Carbon  $date  Tanggal akhir periode
     */
    public function getTrialBalance(int $cooperativeId, $date): array
    {
        $date = Carbon::parse($date);

        $accounts = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $balances = $this->getAccountBalancesUntil($cooperativeId, $date);

        $trialBalance = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $account) {
            $balance = $balances[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];

            // Calculate balance based on normal balance
            $debitAmount = 0;
            $creditAmount = 0;

            if ($account->normal_balance === 'debit') {
                // Normal balance debit: debit - credit
                $netBalance = $balance['debit'] - $balance['credit'];
                if ($netBalance > 0.01) {
                    $debitAmount = $netBalance;
                } elseif ($netBalance < -0.01) {
                    $creditAmount = abs($netBalance);
                }
            } else {
                // Normal balance credit: credit - debit
                $netBalance = $balance['credit'] - $balance['debit'];
                if ($netBalance > 0.01) {
                    $creditAmount = $netBalance;
                } elseif ($netBalance < -0.01) {
                    $debitAmount = abs($netBalance);
                }
            }

            // Skip accounts with zero balance
            if ($debitAmount < 0.01 && $creditAmount < 0.01) {
                continue;
            }

            $trialBalance[] = [
                'account_code' => $account->code,
                'account_name' => $account->name,
                'account_type' => $account->account_type,
                'normal_balance' => $account->normal_balance,
                'category' => $account->category,
                'debit' => $debitAmount,
                'credit' => $creditAmount,
            ];

            $totalDebit += $debitAmount;
            $totalCredit += $creditAmount;
        }

        return [
            'date' => $date->format('Y-m-d'),
            'accounts' => $trialBalance,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'is_balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /**
     * Get Income Statement (Laporan Perhitungan Hasil Usaha / SHU)
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     */
    public function getIncomeStatement(int $cooperativeId, $startDate, $endDate): array
    {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        $allAccounts = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('is_active', true)
            ->whereIn('category', [
                'Pendapatan Operasional',
                'Pendapatan Non Operasional',
                'Harga Pokok Penjualan',
                'Beban Operasional',
                'Beban Non Operasional',
                'Beban Perkoperasian',
                'Beban Lain-lain',
                // Fallback untuk kategori lama (jika ada)
                'Pendapatan',
                'HPP',
                'Beban',
            ])
            ->with(['journalEntryDetails' => function ($query) use ($cooperativeId, $startDate, $endDate) {
                $query->whereHas('journalEntry', function ($q) use ($cooperativeId, $startDate, $endDate) {
                    $q->where('status', 'posted')
                        ->where('journal_type', '!=', 'closing')
                        ->where('cooperative_id', $cooperativeId)
                        ->whereBetween('journal_date', [$startDate, $endDate]);
                });
            }])
            ->get();

        // Group revenues by business unit
        $revenuesByUnit = [];
        $cogsByUnit = []; // HPP juga dikelompokkan per unit
        $expensesData = [];
        $otherIncome = [];
        $otherExpenses = [];

        foreach ($allAccounts as $account) {
            $debit = $account->journalEntryDetails->sum('debit_amount');
            $credit = $account->journalEntryDetails->sum('credit_amount');
            $amount = $account->normal_balance === 'credit' ? $credit - $debit : $debit - $credit;

            if ($amount == 0) {
                continue;
            }

            $accountData = [
                'code' => $account->code,
                'name' => $account->name,
                'amount' => abs($amount),
            ];

            // Categorize accounts berdasarkan COA 4 digit yang sebenarnya
            if ($account->category === 'Pendapatan Operasional' || $account->category === 'Pendapatan') {
                // Group by business unit berdasarkan kode akun 4 digit
                if (str_starts_with($account->code, '4101') || str_starts_with($account->code, '4102')) {
                    // Gerai: 4101, 4102
                    $revenuesByUnit['Gerai Sembako'][] = $accountData;
                } elseif (str_starts_with($account->code, '4103') || str_starts_with($account->code, '4104')) {
                    // Pertanian: 4103, 4104
                    $revenuesByUnit['Hasil Pertanian'][] = $accountData;
                } elseif (str_starts_with($account->code, '4105') || str_starts_with($account->code, '4106')) {
                    // Perikanan/Perternakan: 4105, 4106
                    $revenuesByUnit['Hasil Pertanian'][] = $accountData; // Digabung dengan Pertanian
                } elseif (str_starts_with($account->code, '4107') || str_starts_with($account->code, '4108')) {
                    // Perkebunan: 4107, 4108
                    $revenuesByUnit['Hasil Pertanian'][] = $accountData; // Digabung dengan Pertanian
                } elseif (str_starts_with($account->code, '4109') || str_starts_with($account->code, '4112') || str_starts_with($account->code, '4113')) {
                    // Jasa, denda, dan provisi pinjaman: 4109, 4112, 4113
                    $revenuesByUnit['Unit Simpan Pinjam'][] = $accountData;
                } elseif (str_starts_with($account->code, '4110') || str_starts_with($account->code, '4111')) {
                    // Konsinyasi, Jasa Kurir: 4110, 4111
                    $revenuesByUnit['Gerai Sembako'][] = $accountData; // Digabung dengan Gerai
                } else {
                    $revenuesByUnit['Lainnya'][] = $accountData;
                }
            } elseif ($account->category === 'Pendapatan Non Operasional' || str_starts_with($account->code, '42')) {
                // Pendapatan Non Operasional: 4201-4205 (termasuk 4205 - Pendapatan Lainnya)
                $otherIncome[] = $accountData;
            } elseif ($account->category === 'Harga Pokok Penjualan' || $account->category === 'HPP') {
                // HPP dikelompokkan per unit sesuai dengan pendapatan
                if (str_starts_with($account->code, '5101')) {
                    // HPP Gerai: 5101
                    $cogsByUnit['Gerai Sembako'][] = $accountData;
                } elseif (str_starts_with($account->code, '5102')) {
                    // HPP Pertanian: 5102
                    $cogsByUnit['Hasil Pertanian'][] = $accountData;
                } elseif (str_starts_with($account->code, '5103')) {
                    // HPP Perikanan/Perternakan: 5103
                    $cogsByUnit['Hasil Pertanian'][] = $accountData; // Digabung dengan Pertanian
                } elseif (str_starts_with($account->code, '5104')) {
                    // HPP Perkebunan: 5104
                    $cogsByUnit['Hasil Pertanian'][] = $accountData; // Digabung dengan Pertanian
                } else {
                    // HPP lainnya: 5105
                    $cogsByUnit['Lainnya'][] = $accountData;
                }
            } elseif ($account->category === 'Beban Operasional' || $account->category === 'Beban') {
                // Beban operasional: 5201-5223
                if (str_starts_with($account->code, '52')) {
                    $expensesData[] = $accountData;
                } else {
                    $expensesData[] = $accountData;
                }
            } elseif ($account->category === 'Beban Perkoperasian') {
                // Beban perkoperasian: 5301-5303
                $expensesData[] = $accountData;
            } elseif ($account->category === 'Beban Lain-lain') {
                // Beban lain-lain: 5401 tetap dicatat sebagai beban dalam daftar,
                // tetapi akan dikecualikan dari Total Beban di tampilan (hanya di UI)
                $expensesData[] = $accountData;
            } elseif ($account->category === 'Beban Non Operasional' || str_starts_with($account->code, '7')) {
                // Beban non operasional atau akun dengan kode 7xxx
                $otherExpenses[] = $accountData;
            }
        }

        // Calculate totals
        // Pendapatan usaha (operasional)
        $totalOperatingRevenue = collect($revenuesByUnit)->flatten(1)->sum('amount');
        // Pendapatan non operasional / lain-lain
        $totalCOGS = collect($cogsByUnit)->flatten(1)->sum('amount');
        $totalExpenses = collect($expensesData)->sum('amount');
        $totalOtherIncome = collect($otherIncome)->sum('amount');
        $totalOtherExpenses = collect($otherExpenses)->sum('amount');

        // Total pendapatan = pendapatan usaha + pendapatan lain-lain (42xx)
        $totalRevenue = $totalOperatingRevenue + $totalOtherIncome;

        $memberSummary = $this->summarizeMemberRevenue($revenuesByUnit);

        $taxExpenseCodes = config('accounting.tax_expense_account_codes', ['5210']);
        $taxExpenseBooked = collect($expensesData)
            ->filter(fn (array $row): bool => in_array((string) ($row['code'] ?? ''), $taxExpenseCodes, true))
            ->sum('amount');

        // Beban operasional untuk laba sebelum pajak: exclude akun beban pajak (5210 dll.)
        $totalOperatingExpensesExcludingTax = collect($expensesData)
            ->reject(fn (array $row): bool => in_array((string) ($row['code'] ?? ''), $taxExpenseCodes, true))
            ->sum('amount');

        // Laba kotor tetap dihitung dari pendapatan usaha saja (standar umum)
        $grossProfit = $totalOperatingRevenue - $totalCOGS;
        $operatingIncome = $grossProfit - $totalOperatingExpensesExcludingTax;
        $incomeBeforeTax = $operatingIncome + $totalOtherIncome - $totalOtherExpenses;

        $fallbackRate = (float) config('accounting.fallback_tax_rate_on_revenue', 0.005);
        $taxIsBooked = $taxExpenseBooked > 0.01;
        $tax = $taxIsBooked
            ? round($taxExpenseBooked, 2)
            : round($totalRevenue * $fallbackRate, 2);
        $taxSource = $taxIsBooked ? 'booked' : 'estimated';
        $netIncome = $incomeBeforeTax - $tax;

        // Get other comprehensive income (account 612)
        $otherComprehensiveIncome = 0;
        $account612 = $allAccounts->firstWhere('code', '612');
        if ($account612) {
            $debit = $account612->journalEntryDetails->sum('debit_amount');
            $credit = $account612->journalEntryDetails->sum('credit_amount');
            $otherComprehensiveIncome = $credit - $debit;
        }

        $comprehensiveIncome = $netIncome + $otherComprehensiveIncome;

        return [
            'period_start' => $startDate->format('Y-m-d'),
            'period_end' => $endDate->format('Y-m-d'),
            'revenues' => $revenuesByUnit,
            'total_revenue' => $totalRevenue,
            'member_summary' => $memberSummary,
            'cogs' => $cogsByUnit, // HPP dikelompokkan per unit
            'total_cogs' => $totalCOGS,
            'gross_profit' => $grossProfit,
            'expenses' => $expensesData,
            'total_expenses' => $totalExpenses,
            'other_income' => $otherIncome,
            'other_expenses' => $otherExpenses,
            'operating_income' => $operatingIncome,
            'income_before_tax' => $incomeBeforeTax,
            'tax' => $tax,
            'tax_source' => $taxSource,
            'tax_expense_booked' => round($taxExpenseBooked, 2),
            'tax_label' => $taxIsBooked
                ? 'Beban pajak (jurnal akun '.implode(', ', $taxExpenseCodes).')'
                : sprintf(
                    'Estimasi pajak (%.2f%% × omset; belum ada jurnal Beban Pajak)',
                    $fallbackRate * 100
                ),
            'net_income' => $netIncome,
            'other_comprehensive_income' => $otherComprehensiveIncome,
            'comprehensive_income' => $comprehensiveIncome,
            'shu' => $comprehensiveIncome, // SHU = Sisa Hasil Usaha
        ];
    }

    /**
     * Get Balance Sheet (Laporan Posisi Keuangan)
     *
     * @param  string|Carbon  $date
     */
    public function getBalanceSheet(int $cooperativeId, $date): array
    {
        $date = Carbon::parse($date);

        // Get assets - IMPORTANT: Tampilkan SEMUA akun walaupun saldonya 0
        // untuk memastikan struktur laporan lengkap dan seimbang
        // Akun penyisihan (saldo normal kredit, mis. 1110, 1117) adalah pengurang aset lancar.
        $currentAssets = $this->presentContraAssetsAsDeduction(
            $this->getAccountsByCategory($cooperativeId, 'Aset Lancar', null, $date, true)
        );
        $fixedAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Tetap', null, $date, true);
        // Contra-asset (akumulasi penyusutan) ditampilkan sebagai pengurang,
        // jadi tidak ditampilkan sebagai baris aset tetap utama.
        $fixedAssets = array_values(array_filter($fixedAssets, function (array $asset): bool {
            $name = strtolower((string) ($asset['account_name'] ?? ''));

            return ! str_contains($name, 'akumulasi penyusutan')
                && ! str_contains($name, 'akumulasi depresiasi');
        }));
        $intangibleAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Tak Berwujud', null, $date, true);
        $intangibleAssets = array_values(array_filter($intangibleAssets, function (array $asset): bool {
            $name = strtolower((string) ($asset['account_name'] ?? ''));

            return ! str_contains($name, 'akumulasi amortisasi')
                && ! str_contains($name, 'akumulasi depresiasi');
        }));

        // Get accumulated depreciation / amortization contra-asset accounts
        $accumulatedDepreciation = $this->getAccumulatedDepreciation($cooperativeId, $date);

        // Apply accumulated depreciation to fixed assets
        $fixedAssets = $this->applyDepreciationToFixedAssets($cooperativeId, $fixedAssets, $accumulatedDepreciation);

        // Apply accumulated amortization to intangible assets (mis. 1301 dikurangi 1302)
        $intangibleAssets = $this->applyDepreciationToFixedAssets($cooperativeId, $intangibleAssets, $accumulatedDepreciation);

        // Get liabilities - IMPORTANT: Tampilkan SEMUA akun walaupun saldonya 0
        $currentLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Pendek', null, $date, true);
        $longTermLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Panjang', null, $date, true);

        // Calculate totals for Assets and Liabilities first
        $totalCurrentAssets = array_sum(array_column($currentAssets, 'amount'));
        $totalFixedAssets = array_sum(array_column($fixedAssets, 'net_amount'));
        $totalIntangibleAssets = array_sum(array_column($intangibleAssets, 'net_amount'));
        $totalAssets = $totalCurrentAssets + $totalFixedAssets + $totalIntangibleAssets;

        $totalCurrentLiabilities = array_sum(array_column($currentLiabilities, 'amount'));
        $totalLongTermLiabilities = array_sum(array_column($longTermLiabilities, 'amount'));
        $totalLiabilities = $totalCurrentLiabilities + $totalLongTermLiabilities;

        // IMPORTANT: Get equity from Equity Statement (Ending Balance)
        // Sesuai referensi Excel: Balance Sheet mengambil ekuitas dari Saldo Akhir di Laporan Perubahan Ekuitas
        // bukan langsung dari journal entries
        $equity = [];
        $totalEquity = 0;

        try {
            // Get Equity Statement untuk periode Year-to-Date (awal tahun sampai tanggal laporan)
            $equityStatement = $this->getEquityStatement($cooperativeId, $date->copy()->startOfYear(), $date);

            // Build equity array from ending balances
            // IMPORTANT: Tampilkan SEMUA akun ekuitas walaupun saldonya 0
            // untuk memastikan laporan posisi keuangan tetap seimbang
            foreach ($equityStatement['equity_accounts'] as $account) {
                $equity[] = [
                    'account_code' => $account['account_code'],
                    'account_name' => $account['account_name'],
                    'amount' => $account['ending_balance'],
                ];
                $totalEquity += $account['ending_balance'];
            }

            // If no equity accounts from equity statement, fallback to direct query
            // IMPORTANT: Untuk ekuitas, tampilkan SEMUA akun walaupun saldonya 0
            if (empty($equity)) {
                $equity = $this->getAccountsByCategory($cooperativeId, 'Ekuitas', null, $date, true); // true = include zero balances
                $totalEquity = array_sum(array_column($equity, 'amount'));
            }
        } catch (\Exception $e) {
            // Fallback: jika error getting equity statement, ambil langsung dari journal entries
            Log::warning('Error getting equity from equity statement, using direct query: '.$e->getMessage());
            $equity = $this->getAccountsByCategory($cooperativeId, 'Ekuitas', null, $date, true); // true = include zero balances
            $totalEquity = array_sum(array_column($equity, 'amount'));
        }

        $totalLiabilitiesAndEquity = $totalLiabilities + $totalEquity;

        return [
            'date' => $date->format('Y-m-d'),
            'assets' => [
                'current_assets' => $currentAssets,
                'total_current_assets' => $totalCurrentAssets,
                'fixed_assets' => $fixedAssets,
                'total_fixed_assets' => $totalFixedAssets,
                'intangible_assets' => $intangibleAssets,
                'total_intangible_assets' => $totalIntangibleAssets,
                'total_assets' => $totalAssets,
            ],
            'liabilities' => [
                'current_liabilities' => $currentLiabilities,
                'total_current_liabilities' => $totalCurrentLiabilities,
                'long_term_liabilities' => $longTermLiabilities,
                'total_long_term_liabilities' => $totalLongTermLiabilities,
                'total_liabilities' => $totalLiabilities,
            ],
            'equity' => [
                'equity_accounts' => $equity,
                'total_equity' => $totalEquity,
            ],
            'total_liabilities_and_equity' => $totalLiabilitiesAndEquity,
            'is_balanced' => abs($totalAssets - $totalLiabilitiesAndEquity) < 0.01,
        ];
    }

    /**
     * Get General Ledger (Buku Besar) for specific account
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     */
    public function getGeneralLedger(int $cooperativeId, string $accountCode, $startDate, $endDate): array
    {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        $account = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('code', $accountCode)
            ->firstOrFail();

        // Get beginning balance (before start date)
        $beginningBalance = $this->getAccountBalance($cooperativeId, $account->id, $startDate->copy()->subDay());

        // Get transactions within period
        $transactions = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $startDate, $endDate) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->whereBetween('journal_date', [$startDate, $endDate])
                ->orderBy('journal_date')
                ->orderBy('journal_number');
        })
            ->where('chart_of_account_id', $account->id)
            ->with(['journalEntry'])
            ->get();

        $runningBalance = $account->normal_balance === 'debit'
          ? $beginningBalance['debit'] - $beginningBalance['credit']
          : $beginningBalance['credit'] - $beginningBalance['debit'];

        $ledgerEntries = [];
        foreach ($transactions as $detail) {
            $debit = (float) $detail->debit_amount;
            $credit = (float) $detail->credit_amount;

            // Update running balance based on normal balance
            if ($account->normal_balance === 'debit') {
                $runningBalance += $debit - $credit;
            } else {
                $runningBalance += $credit - $debit;
            }

            $ledgerEntries[] = [
                'journal_entry_id' => $detail->journal_entry_id,
                'date' => $detail->journalEntry->journal_date->format('Y-m-d'),
                'journal_number' => $detail->journalEntry->journal_number,
                'description' => $detail->description ?? $detail->journalEntry->description,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $runningBalance,
            ];
        }

        return [
            'account_code' => $account->code,
            'account_name' => $account->name,
            'account_type' => $account->account_type,
            'normal_balance' => $account->normal_balance,
            'period_start' => $startDate->format('Y-m-d'),
            'period_end' => $endDate->format('Y-m-d'),
            'beginning_balance' => $beginningBalance,
            'transactions' => $ledgerEntries,
            'ending_balance' => $runningBalance,
        ];
    }

    /**
     * Get Cash Flow Statement (Laporan Arus Kas)
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     */
    public function getCashFlowStatement(int $cooperativeId, $startDate, $endDate): array
    {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        if ($this->resolveCashEquivalentAccountIds($cooperativeId) === []) {
            throw new \Exception('Tidak ada akun Kas/Bank aktif. Pastikan ada akun dengan kategori arus kas "Kas / Setara Kas".');
        }

        $beginningCashBalance = $this->getTotalCashEquivalentBalance(
            $cooperativeId,
            $startDate->copy()->subDay()
        );

        // Get cash flows by category (hanya transaksi yang melibatkan Kas atau Bank)
        $operatingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'operating', $startDate, $endDate);
        $investingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'investing', $startDate, $endDate);
        $financingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'financing', $startDate, $endDate);

        $totalOperating = array_sum(array_column($operatingCashFlow, 'net_amount'));
        $totalInvesting = array_sum(array_column($investingCashFlow, 'net_amount'));
        $totalFinancing = array_sum(array_column($financingCashFlow, 'net_amount'));

        $netCashFlow = $totalOperating + $totalInvesting + $totalFinancing;
        $openingBalanceCash = $this->getOpeningBalanceCash($cooperativeId, $startDate, $endDate);
        $endingCashBalance = $beginningCashBalance + $openingBalanceCash + $netCashFlow;

        $endingCashFromBS = $this->getTotalCashEquivalentBalance($cooperativeId, $endDate);

        // Validasi: saldo akhir harus sama dengan total semua akun setara kas
        $isBalanced = abs($endingCashBalance - $endingCashFromBS) < 0.01;

        return [
            'period_start' => $startDate->format('Y-m-d'),
            'period_end' => $endDate->format('Y-m-d'),
            'beginning_cash_balance' => $beginningCashBalance,
            'operating_activities' => [
                'items' => $operatingCashFlow,
                'total' => $totalOperating,
            ],
            'investing_activities' => [
                'items' => $investingCashFlow,
                'total' => $totalInvesting,
            ],
            'financing_activities' => [
                'items' => $financingCashFlow,
                'total' => $totalFinancing,
            ],
            'net_cash_flow' => $netCashFlow,
            'opening_balance_cash' => $openingBalanceCash,
            'ending_cash_balance' => $endingCashBalance,
            'ending_cash_from_balance_sheet' => $endingCashFromBS, // Untuk validasi
            'is_balanced' => $isBalanced, // Validasi saldo akhir = Kas + Bank di Balance Sheet
        ];
    }

    /**
     * Ringkasan arus kas untuk kartu statistik: angka yang sama dengan {@see getCashFlowStatement()}
     * tanpa memuat rincian per transaksi, sehingga tetap ringan untuk jurnal yang sangat banyak.
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     * @return array{beginning_cash_balance: float, operating_total: float, net_cash_flow: float, ending_cash_balance: float, is_balanced: bool}
     */
    public function getCashFlowSummary(int $cooperativeId, $startDate, $endDate): array
    {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        if ($this->resolveCashEquivalentAccountIds($cooperativeId) === []) {
            throw new \Exception('Tidak ada akun Kas/Bank aktif. Pastikan ada akun dengan kategori arus kas "Kas / Setara Kas".');
        }

        $beginningCashBalance = $this->getTotalCashEquivalentBalance($cooperativeId, $startDate->copy()->subDay());

        $totals = $this->queryCashFlowJournalDetailLines($cooperativeId, $startDate, $endDate)
            ->where('journal_entries.journal_type', '!=', 'opening_balance')
            ->whereIn('other_detail_coa.cash_flow_category', ['operating', 'investing', 'financing'])
            ->selectRaw('other_detail_coa.cash_flow_category as category, SUM(jed.debit_amount - jed.credit_amount) as total')
            ->groupBy('other_detail_coa.cash_flow_category')
            ->pluck('total', 'category');

        $netCashFlow = (float) $totals->sum();
        $endingCashBalance = $beginningCashBalance + $this->getOpeningBalanceCash($cooperativeId, $startDate, $endDate) + $netCashFlow;
        $endingCashFromBalanceSheet = $this->getTotalCashEquivalentBalance($cooperativeId, $endDate);

        return [
            'beginning_cash_balance' => $beginningCashBalance,
            'operating_total' => (float) ($totals['operating'] ?? 0),
            'net_cash_flow' => $netCashFlow,
            'ending_cash_balance' => $endingCashBalance,
            'is_balanced' => abs($endingCashBalance - $endingCashFromBalanceSheet) < 0.01,
        ];
    }

    /**
     * Get Equity Statement (Laporan Perubahan Ekuitas)
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     */
    public function getEquityStatement(int $cooperativeId, $startDate, $endDate): array
    {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        $equityAccounts = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('account_type', 'equity')
            ->where('category', 'Ekuitas')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $equityChanges = [];
        $totalBeginning = 0;
        $totalAdditions = 0;
        $totalReductions = 0;
        $totalEnding = 0;

        foreach ($equityAccounts as $account) {
            // Get beginning balance (before start date)
            $beginningBalance = $this->getAccountBalance($cooperativeId, $account->id, $startDate->copy()->subDay());

            // Get ending balance (up to end date)
            $endingBalance = $this->getAccountBalance($cooperativeId, $account->id, $endDate);

            // Get period transactions (between start and end date)
            $periodBalance = $this->getAccountBalanceForPeriod($cooperativeId, $account->id, $startDate, $endDate);

            // Calculate balances based on normal balance
            $beginning = $account->normal_balance === 'debit'
              ? $beginningBalance['debit'] - $beginningBalance['credit']
              : $beginningBalance['credit'] - $beginningBalance['debit'];

            $ending = $account->normal_balance === 'debit'
              ? $endingBalance['debit'] - $endingBalance['credit']
              : $endingBalance['credit'] - $endingBalance['debit'];

            // For equity accounts (normal_balance = credit):
            // - Credit = Penambahan (increase)
            // - Debit = Pengurangan (decrease)
            $additions = $account->normal_balance === 'credit'
              ? $periodBalance['credit']
              : 0;

            $reductions = $account->normal_balance === 'credit'
              ? $periodBalance['debit']
              : 0;

            $equityChanges[] = [
                'account_id' => $account->id,
                'account_code' => $account->code,
                'account_name' => $account->name,
                'normal_balance' => $account->normal_balance,
                'beginning_balance' => $beginning,
                'additions' => $additions,
                'reductions' => $reductions,
                'ending_balance' => $ending,
            ];

            $totalBeginning += $beginning;
            $totalAdditions += $additions;
            $totalReductions += $reductions;
            $totalEnding += $ending;
        }

        // Laba/rugi yang belum dipindahkan ke 3106 lewat jurnal penutup (tahun berjalan, atau tahun lalu yang
        // belum ditutup) selalu disajikan sebagai baris tersendiri, terpisah dari saldo 3106 yang belum dibagi.
        $currentYearShuBeginning = $this->getUnclosedNetIncomeUntil($cooperativeId, $startDate->copy()->subDay());
        $currentYearShuEnding = $this->getUnclosedNetIncomeUntil($cooperativeId, $endDate);
        $currentYearShuChange = $currentYearShuEnding - $currentYearShuBeginning;

        $equityChanges[] = [
            'account_id' => null,
            'account_code' => null,
            'account_name' => self::CURRENT_YEAR_SHU_LABEL,
            'normal_balance' => 'credit',
            'is_current_year_shu' => true,
            'beginning_balance' => $currentYearShuBeginning,
            'additions' => max($currentYearShuChange, 0),
            'reductions' => max(-$currentYearShuChange, 0),
            'ending_balance' => $currentYearShuEnding,
        ];

        $totalBeginning += $currentYearShuBeginning;
        $totalAdditions += max($currentYearShuChange, 0);
        $totalReductions += max(-$currentYearShuChange, 0);
        $totalEnding += $currentYearShuEnding;

        return [
            'period_start' => $startDate->format('Y-m-d'),
            'period_end' => $endDate->format('Y-m-d'),
            'equity_accounts' => $equityChanges,
            'total_beginning_equity' => $totalBeginning,
            'total_additions' => $totalAdditions,
            'total_reductions' => $totalReductions,
            'total_ending_equity' => $totalEnding,
            'total_changes' => $totalEnding - $totalBeginning,
        ];
    }

    /**
     * Rugi akumulasi yang belum tertutup sampai tanggal tertentu: saldo SHU (3106) ditambah laba/rugi yang belum
     * ditutup. Nol bila posisinya laba (SHU tahun lalu yang laba dibagikan lewat RAT, bukan dikurangkan).
     */
    public function getAccumulatedLossUntil(int $cooperativeId, Carbon $date): float
    {
        $shuAccount = AutoJournalService::accountFor(AccountCodes::SHU, $cooperativeId);
        $movement = $shuAccount ? ($this->getAccountBalancesUntil($cooperativeId, $date)[$shuAccount->id] ?? null) : null;
        $shuBalance = $movement ? (float) $movement['credit'] - (float) $movement['debit'] : 0.0;

        return round(max(0.0, -($shuBalance + $this->getUnclosedNetIncomeUntil($cooperativeId, $date))), 2);
    }

    /**
     * Hitung akumulasi laba/rugi (akun pendapatan dan beban) sampai tanggal tertentu.
     * Dipakai sebagai fallback carry-forward SHU jika jurnal penutup belum dibuat.
     */
    protected function getUnclosedNetIncomeUntil(int $cooperativeId, Carbon $date): float
    {
        $rows = DB::table('journal_entry_details as d')
            ->join('journal_entries as je', 'd.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'd.chart_of_account_id', '=', 'coa.id')
            ->where('je.cooperative_id', $cooperativeId)
            ->where('je.status', 'posted')
            ->where('je.journal_date', '<=', $date->format('Y-m-d'))
            ->whereIn('coa.account_type', ['revenue', 'expense'])
            ->selectRaw('coa.account_type, coa.normal_balance, SUM(d.debit_amount) as total_debit, SUM(d.credit_amount) as total_credit')
            ->groupBy('coa.account_type', 'coa.normal_balance')
            ->get();

        $netIncome = 0.0;

        foreach ($rows as $row) {
            $debit = (float) ($row->total_debit ?? 0);
            $credit = (float) ($row->total_credit ?? 0);

            if ($row->account_type === 'revenue') {
                $revenueAmount = $row->normal_balance === 'debit'
                    ? $debit - $credit
                    : $credit - $debit;
                $netIncome += $revenueAmount;

                continue;
            }

            $expenseAmount = $row->normal_balance === 'credit'
                ? $credit - $debit
                : $debit - $credit;
            $netIncome -= $expenseAmount;
        }

        return $netIncome;
    }

    /**
     * HELPER METHODS
     */

    /**
     * Pendapatan usaha dari anggota vs bukan anggota, dari pasangan akun COA (kode ganjil 4101-4107 = anggota,
     * genap 4102-4108 = non anggota; jasa, denda, dan provisi pinjaman selalu dari anggota).
     * Dasar menilai porsi SHU yang berasal dari transaksi dengan anggota.
     *
     * @param  array<string, array<int, array{code: string, amount: float}>>  $revenuesByUnit
     * @return array{member: float, non_member: float, undifferentiated: float, member_percentage: float}
     */
    protected function summarizeMemberRevenue(array $revenuesByUnit): array
    {
        $memberCodes = ['4101', '4103', '4105', '4107', '4109', '4112', '4113'];
        $nonMemberCodes = ['4102', '4104', '4106', '4108'];

        $member = $nonMember = $undifferentiated = 0.0;

        foreach ($revenuesByUnit as $revenues) {
            foreach ($revenues as $revenue) {
                $amount = (float) $revenue['amount'];

                if (in_array($revenue['code'], $memberCodes, true)) {
                    $member += $amount;
                } elseif (in_array($revenue['code'], $nonMemberCodes, true)) {
                    $nonMember += $amount;
                } else {
                    $undifferentiated += $amount;
                }
            }
        }

        $differentiated = $member + $nonMember;

        return [
            'member' => $member,
            'non_member' => $nonMember,
            'undifferentiated' => $undifferentiated,
            'member_percentage' => $differentiated > 0 ? round($member / $differentiated * 100, 2) : 0.0,
        ];
    }

    /**
     * Total debit dan kredit seluruh akun sampai tanggal tertentu dalam satu query (hanya jurnal posted).
     *
     * @return array<int, array{debit: float, credit: float}> dikunci dengan id akun
     */
    public function getAccountBalancesUntil(int $cooperativeId, Carbon $date): array
    {
        return $this->aggregateAccountTotals($cooperativeId, fn ($query) => $query->where('j.journal_date', '<=', $date->toDateString()));
    }

    /**
     * Total debit dan kredit seluruh akun dalam rentang tanggal, dalam satu query (hanya jurnal posted).
     *
     * @return array<int, array{debit: float, credit: float}> dikunci dengan id akun
     */
    public function getAccountMovementsBetween(int $cooperativeId, Carbon $startDate, Carbon $endDate): array
    {
        return $this->aggregateAccountTotals(
            $cooperativeId,
            fn ($query) => $query->whereBetween('j.journal_date', [$startDate->toDateString(), $endDate->toDateString()])
        );
    }

    /**
     * Mutasi satu akun (menurut kode, akun koperasi didahulukan) dalam rentang tanggal.
     *
     * @return array{debit: float, credit: float}
     */
    public function getAccountMovementByCode(int $cooperativeId, string $accountCode, Carbon $startDate, Carbon $endDate): array
    {
        $account = AutoJournalService::accountFor($accountCode, $cooperativeId);

        if (! $account) {
            return ['debit' => 0.0, 'credit' => 0.0];
        }

        return $this->getAccountMovementsBetween($cooperativeId, $startDate, $endDate)[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
    }

    /**
     * @param  \Closure(QueryBuilder): mixed  $constrainDate
     * @return array<int, array{debit: float, credit: float}>
     */
    protected function aggregateAccountTotals(int $cooperativeId, \Closure $constrainDate): array
    {
        $query = DB::table('journal_entry_details as d')
            ->join('journal_entries as j', 'j.id', '=', 'd.journal_entry_id')
            ->where('j.cooperative_id', $cooperativeId)
            ->where('j.status', 'posted')
            ->whereNull('j.deleted_at');

        $constrainDate($query);

        return $query
            ->groupBy('d.chart_of_account_id')
            ->selectRaw('d.chart_of_account_id as account_id, SUM(d.debit_amount) as total_debit, SUM(d.credit_amount) as total_credit')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->account_id => ['debit' => (float) $row->total_debit, 'credit' => (float) $row->total_credit]])
            ->all();
    }

    /**
     * Get account balance up to a specific date
     *
     * @return array ['debit' => float, 'credit' => float]
     */
    public function getAccountBalance(int $cooperativeId, int $accountId, Carbon $date): array
    {
        $balance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $date) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->where('journal_date', '<=', $date);
        })
            ->where('chart_of_account_id', $accountId)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        return [
            'debit' => (float) ($balance->total_debit ?? 0),
            'credit' => (float) ($balance->total_credit ?? 0),
        ];
    }

    /**
     * Get account balance for a specific period (between start and end date)
     *
     * @return array ['debit' => float, 'credit' => float]
     */
    protected function getAccountBalanceForPeriod(int $cooperativeId, int $accountId, Carbon $startDate, Carbon $endDate): array
    {
        $balance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $startDate, $endDate) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->whereBetween('journal_date', [$startDate, $endDate]);
        })
            ->where('chart_of_account_id', $accountId)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        return [
            'debit' => (float) ($balance->total_debit ?? 0),
            'credit' => (float) ($balance->total_credit ?? 0),
        ];
    }

    /**
     * Get accounts by category with their balances
     */
    protected function getAccountsByCategory(int $cooperativeId, string $category, ?Carbon $startDate, Carbon $endDate, bool $includeZeroBalances = false): array
    {
        $accounts = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('category', $category)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $zero = ['debit' => 0.0, 'credit' => 0.0];
        $beginningBalances = $startDate ? $this->getAccountBalancesUntil($cooperativeId, $startDate->copy()->subDay()) : [];
        $endingBalances = $this->getAccountBalancesUntil($cooperativeId, $endDate);

        $result = [];
        foreach ($accounts as $account) {
            if ($startDate) {
                // For income statement (period-based)
                $beginningBalance = $beginningBalances[$account->id] ?? $zero;
                $endingBalance = $endingBalances[$account->id] ?? $zero;

                $beginning = $account->normal_balance === 'debit'
                  ? $beginningBalance['debit'] - $beginningBalance['credit']
                  : $beginningBalance['credit'] - $beginningBalance['debit'];

                $ending = $account->normal_balance === 'debit'
                  ? $endingBalance['debit'] - $endingBalance['credit']
                  : $endingBalance['credit'] - $endingBalance['debit'];

                $amount = $ending - $beginning;
            } else {
                // For balance sheet (point in time)
                $balance = $endingBalances[$account->id] ?? $zero;
                $amount = $account->normal_balance === 'debit'
                  ? $balance['debit'] - $balance['credit']
                  : $balance['credit'] - $balance['debit'];
            }

            // Skip zero balances (kecuali untuk ekuitas yang harus selalu ditampilkan)
            if (! $includeZeroBalances && abs($amount) < 0.01) {
                continue;
            }

            $result[] = [
                'account_code' => $account->code,
                'account_name' => $account->name,
                'normal_balance' => $account->normal_balance,
                // Keep signed amount so totals (LPK) remain mathematically correct.
                'amount' => $amount,
            ];
        }

        return $result;
    }

    /**
     * Akun aset bersaldo normal kredit (penyisihan) disajikan bernilai negatif agar mengurangi total aset.
     *
     * @param  array<int, array{account_code: string, account_name: string, normal_balance: string, amount: float}>  $assets
     * @return array<int, array{account_code: string, account_name: string, normal_balance: string, amount: float, is_contra: bool}>
     */
    protected function presentContraAssetsAsDeduction(array $assets): array
    {
        return array_map(function (array $asset): array {
            $isContra = $asset['normal_balance'] === 'credit';

            return [
                ...$asset,
                'amount' => $isContra ? -$asset['amount'] : $asset['amount'],
                'is_contra' => $isContra,
            ];
        }, $assets);
    }

    /**
     * Get accumulated depreciation accounts and their balances
     *
     * @return array Array of accumulated depreciation accounts with balances
     */
    protected function getAccumulatedDepreciation(int $cooperativeId, Carbon $date): array
    {
        // Identify accumulated depreciation accounts by name or code pattern
        // Common patterns: "Akumulasi Penyusutan", "Akumulasi Depresiasi", codes like 1202, 1204, 1206, 1208, 1211
        $depreciationAccounts = $this->chartOfAccountsForCooperative($cooperativeId)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('name', 'like', '%Akumulasi%Penyusutan%')
                    ->orWhere('name', 'like', '%Akumulasi%Amortisasi%')
                    ->orWhere('name', 'like', '%Akumulasi%Depresiasi%')
                    ->orWhere('name', 'like', '%Accumulated%Depreciation%')
                    ->orWhereIn('code', ['1202', '1204', '1206', '1208', '1211', '1205', '1302']);
            })
            ->orderBy('code')
            ->get();

        $result = [];
        foreach ($depreciationAccounts as $account) {
            $balance = $this->getAccountBalance($cooperativeId, $account->id, $date);

            // Accumulated depreciation has normal_balance = 'credit'
            // Balance = credit - debit (because it's a contra asset)
            $amount = $account->normal_balance === 'credit'
              ? $balance['credit'] - $balance['debit']
              : $balance['debit'] - $balance['credit'];

            // Only include if there's a balance
            if (abs($amount) > 0.01) {
                $result[] = [
                    'account_id' => $account->id,
                    'account_code' => $account->code,
                    'account_name' => $account->name,
                    'amount' => abs($amount),
                ];
            }
        }

        return $result;
    }

    /**
     * Apply accumulated depreciation to fixed assets
     * Maps depreciation accounts to fixed asset accounts and calculates net value
     *
     * @return array Fixed assets with net_amount (after depreciation)
     */
    protected function applyDepreciationToFixedAssets(int $cooperativeId, array $fixedAssets, array $accumulatedDepreciation): array
    {
        $result = [];
        $usedDepAccountIds = [];

        foreach ($fixedAssets as $asset) {
            $assetCode = $asset['account_code'];
            $assetName = $asset['account_name'];
            $grossAmount = $asset['amount'];

            // Find matching depreciation account
            $depreciationAmount = 0;
            $depreciationAccount = null;

            // Strategy 1: matching eksplisit dari relasi FixedAsset -> accumulationAccount.
            $assetAccount = $this->chartOfAccountsForCooperative($cooperativeId)
                ->where('code', $assetCode)
                ->first();

            if ($assetAccount) {
                $fixedAsset = FixedAsset::query()
                    ->where('chart_of_account_id', $assetAccount->id)
                    ->where('cooperative_id', $cooperativeId)
                    ->first();

                if ($fixedAsset && $fixedAsset->accumulationAccount) {
                    foreach ($accumulatedDepreciation as $dep) {
                        if (
                            $dep['account_id'] == $fixedAsset->accumulationAccount->id
                            && ! in_array($dep['account_id'], $usedDepAccountIds, true)
                        ) {
                            $depreciationAmount = $dep['amount'];
                            $depreciationAccount = $dep;
                            $usedDepAccountIds[] = $dep['account_id'];
                            break;
                        }
                    }
                }
            }

            // Strategy 2: fallback berbasis pola kode berurutan (1201->1202, 1203->1204, dst).
            if ($depreciationAmount == 0) {
                $assetCodeNum = (int) $assetCode;

                foreach ($accumulatedDepreciation as $dep) {
                    $depCodeNum = (int) ($dep['account_code'] ?? 0);
                    $depAccountId = (int) ($dep['account_id'] ?? 0);

                    if ($depAccountId > 0 && in_array($depAccountId, $usedDepAccountIds, true)) {
                        continue;
                    }

                    if ($depCodeNum === $assetCodeNum + 1) {
                        $depreciationAmount = $dep['amount'];
                        $depreciationAccount = $dep;
                        if ($depAccountId > 0) {
                            $usedDepAccountIds[] = $depAccountId;
                        }
                        break;
                    }
                }
            }

            // Calculate net amount
            $netAmount = max(0, $grossAmount - $depreciationAmount);

            $result[] = [
                'account_code' => $assetCode,
                'account_name' => $assetName,
                'gross_amount' => $grossAmount, // Nilai perolehan
                'depreciation_amount' => $depreciationAmount, // Akumulasi penyusutan
                'net_amount' => $netAmount, // Nilai bersih
                'depreciation_account' => $depreciationAccount,
            ];
        }

        return $result;
    }

    /**
     * Get cash flow by category (Direct Method - based on Kas transactions)
     */
    /**
     * Kas dan bank yang berasal dari jurnal saldo awal migrasi pada periode ini. Ini saldo bawaan
     * dari pembukuan lama, bukan arus kas kegiatan, sehingga dilaporkan terpisah.
     */
    public function getOpeningBalanceCash(int $cooperativeId, $startDate, $endDate): float
    {
        $accountIds = $this->resolveCashEquivalentAccountIds($cooperativeId);

        if ($accountIds === []) {
            return 0.0;
        }

        $row = DB::table('journal_entry_details as jed')
            ->join('journal_entries', 'jed.journal_entry_id', '=', 'journal_entries.id')
            ->whereIn('jed.chart_of_account_id', $accountIds)
            ->where('journal_entries.cooperative_id', $cooperativeId)
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.journal_type', 'opening_balance')
            ->whereBetween('journal_entries.journal_date', [Carbon::parse($startDate)->format('Y-m-d'), Carbon::parse($endDate)->format('Y-m-d')])
            ->selectRaw('COALESCE(SUM(jed.debit_amount - jed.credit_amount), 0) as total')
            ->first();

        return (float) ($row->total ?? 0);
    }

    protected function getCashFlowByCategory(int $cooperativeId, string $cashFlowCategory, Carbon $startDate, Carbon $endDate): array
    {
        $cashFlowCategory = match (strtolower($cashFlowCategory)) {
            'operasional', 'operasi', 'operating' => 'operating',
            'investasi', 'investing' => 'investing',
            'pendanaan', 'financing' => 'financing',
            default => strtolower($cashFlowCategory),
        };

        if ($this->resolveCashEquivalentAccountIds($cooperativeId) === []) {
            return [];
        }

        $cashFlowItems = $this->queryCashFlowJournalDetailLines($cooperativeId, $startDate, $endDate)
            ->where('journal_entries.journal_type', '!=', 'opening_balance')
            ->where('other_detail_coa.cash_flow_category', $cashFlowCategory)
            ->select([
                'other_detail_coa.code as account_code',
                'other_detail_coa.name as account_name',
                DB::raw('(jed.debit_amount - jed.credit_amount) as net_amount'),
            ])
            ->get()
            ->groupBy('account_code')
            ->map(function ($group) {
                return [
                    'account_code' => $group->first()->account_code,
                    'account_name' => $group->first()->account_name,
                    'description' => $group->first()->account_name,
                    'net_amount' => (float) $group->sum('net_amount'),
                ];
            })
            ->sortBy('account_code')
            ->values()
            ->toArray();

        return $cashFlowItems;
    }

    /**
     * Basis query laporan arus kas: satu baris per detail Kas/Bank, dengan satu akun lawan representatif
     * (baris non-kas bernilai terbesar yang punya cash_flow_category) agar mutasi kas tidak terduplikasi.
     *
     * @param  string|Carbon  $startDate
     * @param  string|Carbon  $endDate
     */
    public function queryCashFlowJournalDetailLines(int $cooperativeId, $startDate, $endDate): QueryBuilder
    {
        $start = Carbon::parse($startDate)->format('Y-m-d');
        $end = Carbon::parse($endDate)->format('Y-m-d');

        $cashEquivalentIds = $this->resolveCashEquivalentAccountIds($cooperativeId);

        // Tanpa akun kas, join tetap dipasang agar pemanggil bisa memilih dan mengurutkan
        // kolomnya; whereIn dengan daftar kosong sudah menghasilkan nol baris.
        $idsSql = $cashEquivalentIds === [] ? '0' : implode(',', $cashEquivalentIds);

        // Akun lawan representatif dipilih lewat anti-join (NOT EXISTS baris yang lebih besar dalam
        // jurnal yang sama), bukan "other_detail.id = (subquery berkorelasi)". Bentuk lama tidak bisa
        // memakai indeks sehingga setiap baris dibandingkan dengan seluruh tabel detail (kuadratik).
        return DB::table('journal_entry_details as jed')
            ->join('journal_entries', 'jed.journal_entry_id', '=', 'journal_entries.id')
            ->join('journal_entry_details as other_detail', function ($join) use ($idsSql) {
                $join->on('other_detail.journal_entry_id', '=', 'jed.journal_entry_id')
                    ->whereRaw("other_detail.chart_of_account_id NOT IN ({$idsSql})");
            })
            ->join('chart_of_accounts as other_detail_coa', 'other_detail.chart_of_account_id', '=', 'other_detail_coa.id')
            ->whereNotExists(function ($query) use ($idsSql) {
                $query->select(DB::raw(1))
                    ->from('journal_entry_details as better')
                    ->join('chart_of_accounts as better_coa', 'better.chart_of_account_id', '=', 'better_coa.id')
                    ->whereColumn('better.journal_entry_id', 'other_detail.journal_entry_id')
                    ->whereRaw("better.chart_of_account_id NOT IN ({$idsSql})")
                    ->whereNotNull('better_coa.cash_flow_category')
                    ->whereRaw('(
                        (COALESCE(better.debit_amount, 0) + COALESCE(better.credit_amount, 0)) > (COALESCE(other_detail.debit_amount, 0) + COALESCE(other_detail.credit_amount, 0))
                        OR (
                            (COALESCE(better.debit_amount, 0) + COALESCE(better.credit_amount, 0)) = (COALESCE(other_detail.debit_amount, 0) + COALESCE(other_detail.credit_amount, 0))
                            AND better.id < other_detail.id
                        )
                    )');
            })
            ->whereIn('jed.chart_of_account_id', $cashEquivalentIds)
            ->where('journal_entries.cooperative_id', $cooperativeId)
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.journal_date', [$start, $end])
            ->whereNotNull('other_detail_coa.cash_flow_category');
    }

    /**
     * @return array<int, int>
     */
    protected function resolveCashEquivalentAccountIds(int $cooperativeId): array
    {
        return $this->chartOfAccountsForCooperative($cooperativeId)
            ->cashEquivalent()
            ->orderBy('code')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Total saldo semua akun setara kas (Kas, Bank, sub-rekening bank) pada tanggal tertentu.
     */
    protected function getTotalCashEquivalentBalance(int $cooperativeId, Carbon $date): float
    {
        $accountIds = $this->resolveCashEquivalentAccountIds($cooperativeId);

        if ($accountIds === []) {
            return 0.0;
        }

        // Satu query untuk semua akun kas/bank (sebelumnya satu query per akun).
        $balance = JournalEntryDetail::whereHas('journalEntry', function ($query) use ($cooperativeId, $date) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('status', 'posted')
                ->where('journal_date', '<=', $date);
        })
            ->whereIn('chart_of_account_id', $accountIds)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        return (float) ($balance->total_debit ?? 0) - (float) ($balance->total_credit ?? 0);
    }
}
