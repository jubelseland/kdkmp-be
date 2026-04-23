<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk generate laporan keuangan koperasi
 * Sesuai dengan standar akuntansi koperasi Indonesia
 */
class FinancialReportService
{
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
   * @param int $cooperativeId
   * @param string|Carbon $date Tanggal akhir periode
   * @return array
   */
  public function getTrialBalance(int $cooperativeId, $date): array
  {
    $date = Carbon::parse($date);

    $accounts = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('is_active', true)
      ->orderBy('code')
      ->get();

    $trialBalance = [];
    $totalDebit = 0;
    $totalCredit = 0;

    foreach ($accounts as $account) {
      $balance = $this->getAccountBalance($cooperativeId, $account->id, $date);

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
   * @param int $cooperativeId
   * @param string|Carbon $startDate
   * @param string|Carbon $endDate
   * @return array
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

      if ($amount == 0) continue;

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
        } elseif (str_starts_with($account->code, '4109')) {
          // Jasa Pinjaman: 4109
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

    // Laba kotor tetap dihitung dari pendapatan usaha saja (standar umum)
    $grossProfit = $totalOperatingRevenue - $totalCOGS;
    $operatingIncome = $grossProfit - $totalExpenses;
    $incomeBeforeTax = $operatingIncome + $totalOtherIncome - $totalOtherExpenses;

    // Tax calculation (0.5% of revenue)
    $tax = $totalRevenue * 0.005;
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
      'net_income' => $netIncome,
      'other_comprehensive_income' => $otherComprehensiveIncome,
      'comprehensive_income' => $comprehensiveIncome,
      'shu' => $comprehensiveIncome, // SHU = Sisa Hasil Usaha
    ];
  }

  /**
   * Get Balance Sheet (Laporan Posisi Keuangan)
   *
   * @param int $cooperativeId
   * @param string|Carbon $date
   * @return array
   */
  public function getBalanceSheet(int $cooperativeId, $date): array
  {
    $date = Carbon::parse($date);

    // Get assets - IMPORTANT: Tampilkan SEMUA akun walaupun saldonya 0
    // untuk memastikan struktur laporan lengkap dan seimbang
    $currentAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Lancar', null, $date, true);
    $fixedAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Tetap', null, $date, true);

    // Get accumulated depreciation accounts
    $accumulatedDepreciation = $this->getAccumulatedDepreciation($cooperativeId, $date);

    // Apply accumulated depreciation to fixed assets
    $fixedAssets = $this->applyDepreciationToFixedAssets($cooperativeId, $fixedAssets, $accumulatedDepreciation);

    // Get liabilities - IMPORTANT: Tampilkan SEMUA akun walaupun saldonya 0
    $currentLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Pendek', null, $date, true);
    $longTermLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Panjang', null, $date, true);

    // Calculate totals for Assets and Liabilities first
    $totalCurrentAssets = array_sum(array_column($currentAssets, 'amount'));
    $totalFixedAssets = array_sum(array_column($fixedAssets, 'net_amount'));
    $totalAssets = $totalCurrentAssets + $totalFixedAssets;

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
          'amount' => abs($account['ending_balance']), // Always positive for display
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
      Log::warning('Error getting equity from equity statement, using direct query: ' . $e->getMessage());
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
   * @param int $cooperativeId
   * @param string $accountCode
   * @param string|Carbon $startDate
   * @param string|Carbon $endDate
   * @return array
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
   * @param int $cooperativeId
   * @param string|Carbon $startDate
   * @param string|Carbon $endDate
   * @return array
   */
  public function getCashFlowStatement(int $cooperativeId, $startDate, $endDate): array
  {
    $startDate = Carbon::parse($startDate);
    $endDate = Carbon::parse($endDate);

    $cashAccount = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('code', '1101')
      ->where('is_active', true)
      ->first();

    $bankAccount = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('code', '1102')
      ->where('is_active', true)
      ->first();

    if (!$cashAccount && !$bankAccount) {
      throw new \Exception('Akun Kas (1101) atau Bank (1102) tidak ditemukan');
    }

    // Get beginning cash and bank balance (Kas + Bank)
    $beginningCashBalance = 0;
    if ($cashAccount) {
      $beginningCash = $this->getAccountBalance($cooperativeId, $cashAccount->id, $startDate->copy()->subDay());
      $beginningCashBalance += $beginningCash['debit'] - $beginningCash['credit'];
    }
    if ($bankAccount) {
      $beginningBank = $this->getAccountBalance($cooperativeId, $bankAccount->id, $startDate->copy()->subDay());
      $beginningCashBalance += $beginningBank['debit'] - $beginningBank['credit'];
    }

    // Get cash flows by category (hanya transaksi yang melibatkan Kas atau Bank)
    $operatingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Operasional', $startDate, $endDate);
    $investingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Investasi', $startDate, $endDate);
    $financingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Pendanaan', $startDate, $endDate);

    $totalOperating = array_sum(array_column($operatingCashFlow, 'net_amount'));
    $totalInvesting = array_sum(array_column($investingCashFlow, 'net_amount'));
    $totalFinancing = array_sum(array_column($financingCashFlow, 'net_amount'));

    $netCashFlow = $totalOperating + $totalInvesting + $totalFinancing;
    $endingCashBalance = $beginningCashBalance + $netCashFlow;

    // Get ending cash and bank balance for validation (Kas + Bank dari Balance Sheet)
    $endingCashFromBS = 0;
    if ($cashAccount) {
      $endingCash = $this->getAccountBalance($cooperativeId, $cashAccount->id, $endDate);
      $endingCashFromBS += $endingCash['debit'] - $endingCash['credit'];
    }
    if ($bankAccount) {
      $endingBank = $this->getAccountBalance($cooperativeId, $bankAccount->id, $endDate);
      $endingCashFromBS += $endingBank['debit'] - $endingBank['credit'];
    }

    // Validasi: saldo akhir harus sama dengan Kas + Bank di Balance Sheet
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
      'ending_cash_balance' => $endingCashBalance,
      'ending_cash_from_balance_sheet' => $endingCashFromBS, // Untuk validasi
      'is_balanced' => $isBalanced, // Validasi saldo akhir = Kas + Bank di Balance Sheet
    ];
  }

  /**
   * Get Equity Statement (Laporan Perubahan Ekuitas)
   *
   * @param int $cooperativeId
   * @param string|Carbon $startDate
   * @param string|Carbon $endDate
   * @return array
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

    // Get current period SHU from Income Statement (untuk akun 3106)
    $currentPeriodShu = 0;
    try {
      $incomeStatement = $this->getIncomeStatement($cooperativeId, $startDate, $endDate);
      $currentPeriodShu = $incomeStatement['income_before_tax'] ?? 0;
    } catch (\Exception $e) {
      Log::warning('Error getting income statement for SHU in equity statement: ' . $e->getMessage());
    }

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

      // IMPORTANT: Untuk akun 3106 (Sisa Hasil Usaha), tambahkan SHU periode berjalan
      // jika belum ada jurnal penutup (ending balance dari journal = 0)
      if ($account->code === '3106' && abs($ending) < 0.01 && $currentPeriodShu != 0) {
        $ending += $currentPeriodShu;
        $additions += $currentPeriodShu; // SHU periode berjalan dianggap sebagai penambahan
      }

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
   * HELPER METHODS
   */

  /**
   * Get account balance up to a specific date
   *
   * @param int $cooperativeId
   * @param int $accountId
   * @param Carbon $date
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
   * @param int $cooperativeId
   * @param int $accountId
   * @param Carbon $startDate
   * @param Carbon $endDate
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
   *
   * @param int $cooperativeId
   * @param string $category
   * @param Carbon|null $startDate
   * @param Carbon $endDate
   * @param bool $includeZeroBalances
   * @return array
   */
  protected function getAccountsByCategory(int $cooperativeId, string $category, ?Carbon $startDate, Carbon $endDate, bool $includeZeroBalances = false): array
  {
    $accounts = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('category', $category)
      ->where('is_active', true)
      ->orderBy('code')
      ->get();

    $result = [];
    foreach ($accounts as $account) {
      if ($startDate) {
        // For income statement (period-based)
        $beginningBalance = $this->getAccountBalance($cooperativeId, $account->id, $startDate->copy()->subDay());
        $endingBalance = $this->getAccountBalance($cooperativeId, $account->id, $endDate);

        $beginning = $account->normal_balance === 'debit'
          ? $beginningBalance['debit'] - $beginningBalance['credit']
          : $beginningBalance['credit'] - $beginningBalance['debit'];

        $ending = $account->normal_balance === 'debit'
          ? $endingBalance['debit'] - $endingBalance['credit']
          : $endingBalance['credit'] - $endingBalance['debit'];

        $amount = $ending - $beginning;
      } else {
        // For balance sheet (point in time)
        $balance = $this->getAccountBalance($cooperativeId, $account->id, $endDate);
        $amount = $account->normal_balance === 'debit'
          ? $balance['debit'] - $balance['credit']
          : $balance['credit'] - $balance['debit'];
      }

      // Skip zero balances (kecuali untuk ekuitas yang harus selalu ditampilkan)
      if (!$includeZeroBalances && abs($amount) < 0.01) {
        continue;
      }

      $result[] = [
        'account_code' => $account->code,
        'account_name' => $account->name,
        'amount' => abs($amount), // Always positive for display
      ];
    }

    return $result;
  }

  /**
   * Get accumulated depreciation accounts and their balances
   *
   * @param int $cooperativeId
   * @param Carbon $date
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
          ->orWhere('name', 'like', '%Akumulasi%Depresiasi%')
          ->orWhere('name', 'like', '%Accumulated%Depreciation%')
          ->orWhereIn('code', ['1202', '1204', '1206', '1208', '1211', '1205']);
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
   * @param int $cooperativeId
   * @param array $fixedAssets
   * @param array $accumulatedDepreciation
   * @return array Fixed assets with net_amount (after depreciation)
   */
  protected function applyDepreciationToFixedAssets(int $cooperativeId, array $fixedAssets, array $accumulatedDepreciation): array
  {
    // Create a map of depreciation accounts by code prefix or name matching
    // Strategy: Match depreciation account to fixed asset account
    // Common pattern: If fixed asset is 1201 (Tanah), depreciation might be 1202 (Akumulasi Penyusutan Tanah)
    // Or match by name similarity

    $result = [];

    foreach ($fixedAssets as $asset) {
      $assetCode = $asset['account_code'];
      $assetName = $asset['account_name'];
      $grossAmount = $asset['amount'];

      // Find matching depreciation account
      $depreciationAmount = 0;
      $depreciationAccount = null;

      // Strategy 1: Match by code pattern (e.g., 1201 -> 1202, 1203 -> 1204)
      // Try to find depreciation account with code that follows the pattern
      foreach ($accumulatedDepreciation as $dep) {
        // Check if depreciation account code is close to asset code
        // Or check if names are related
        $depCode = $dep['account_code'];
        $depName = $dep['account_name'];

        // Match by code proximity (e.g., 1201 asset -> 1202 depreciation)
        $assetCodeNum = (int) $assetCode;
        $depCodeNum = (int) $depCode;

        // If depreciation code is asset code + 1, or if names match
        if (
          $depCodeNum === $assetCodeNum + 1 ||
          stripos($depName, substr($assetName, 0, 10)) !== false ||
          (stripos($depName, 'Akumulasi') !== false &&
            (stripos($depName, $assetName) !== false ||
              stripos($assetName, str_replace(['Akumulasi Penyusutan', 'Akumulasi Depresiasi'], '', $depName)) !== false))
        ) {
          $depreciationAmount = $dep['amount'];
          $depreciationAccount = $dep;
          break;
        }
      }

      // Strategy 2: If no match found, try to match by FixedAsset model relationships
      if ($depreciationAmount == 0) {
        $assetAccount = $this->chartOfAccountsForCooperative($cooperativeId)
          ->where('code', $assetCode)
          ->first();
        if ($assetAccount) {
          // Try to find FixedAsset that uses this account
          $fixedAsset = \App\Models\FixedAsset::where('chart_of_account_id', $assetAccount->id)
            ->where('cooperative_id', $cooperativeId ?? null)
            ->first();

          if ($fixedAsset && $fixedAsset->accumulationAccount) {
            // Find the depreciation amount for this accumulation account
            foreach ($accumulatedDepreciation as $dep) {
              if ($dep['account_id'] == $fixedAsset->accumulationAccount->id) {
                $depreciationAmount = $dep['amount'];
                $depreciationAccount = $dep;
                break;
              }
            }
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
   *
   * @param int $cooperativeId
   * @param string $cashFlowCategory
   * @param Carbon $startDate
   * @param Carbon $endDate
   * @return array
   */
  protected function getCashFlowByCategory(int $cooperativeId, string $cashFlowCategory, Carbon $startDate, Carbon $endDate): array
  {
    $cashAccount = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('code', '1101')
      ->where('is_active', true)
      ->first();

    $bankAccount = $this->chartOfAccountsForCooperative($cooperativeId)
      ->where('code', '1102')
      ->where('is_active', true)
      ->first();

    if (!$cashAccount && !$bankAccount) {
      return [];
    }

    // Collect cash equivalent account IDs (Kas dan Bank)
    $cashEquivalentIds = [];
    if ($cashAccount) {
      $cashEquivalentIds[] = $cashAccount->id;
    }
    if ($bankAccount) {
      $cashEquivalentIds[] = $bankAccount->id;
    }

    if (empty($cashEquivalentIds)) {
      return [];
    }

    // Get all journal entries that involve Kas or Bank and have the specified cash flow category
    // Logika: Cari transaksi jurnal yang memiliki detail dengan akun Kas/Bank DAN detail dengan akun lain yang memiliki cash_flow_category
    // Query ini konsisten dengan query di ListCashFlowReports
    $cashFlowItems = DB::table('journal_entry_details')
      ->select([
        'journal_entries.description as account_name',
        'other_detail_coa.cash_flow_category as category',
        DB::raw('(journal_entry_details.debit_amount - journal_entry_details.credit_amount) as net_amount'),
      ])
      ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
      ->join('journal_entry_details as other_detail', function ($join) use ($cashEquivalentIds) {
        $join->on('journal_entry_details.journal_entry_id', '=', 'other_detail.journal_entry_id')
          ->whereNotIn('other_detail.chart_of_account_id', $cashEquivalentIds);
      })
      ->join('chart_of_accounts as other_detail_coa', 'other_detail.chart_of_account_id', '=', 'other_detail_coa.id')
      ->whereIn('journal_entry_details.chart_of_account_id', $cashEquivalentIds)
      ->where('journal_entries.cooperative_id', $cooperativeId)
      ->where('journal_entries.status', 'posted')
      ->whereBetween('journal_entries.journal_date', [$startDate, $endDate])
      ->whereNotNull('other_detail_coa.cash_flow_category')
      ->where('other_detail_coa.cash_flow_category', $cashFlowCategory)
      ->groupBy('journal_entry_details.journal_entry_id', 'other_detail_coa.cash_flow_category', 'journal_entry_details.debit_amount', 'journal_entry_details.credit_amount', 'journal_entries.description')
      ->get()
      ->groupBy('account_name')
      ->map(function ($group) {
        return [
          'account_name' => $group->first()->account_name,
          'description' => $group->first()->account_name,
          'net_amount' => (float) $group->sum('net_amount'),
        ];
      })
      ->values()
      ->toArray();

    return $cashFlowItems;
  }
}
