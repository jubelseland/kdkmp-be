<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Service untuk generate laporan keuangan koperasi
 * Sesuai dengan standar akuntansi koperasi Indonesia
 */
class FinancialReportService
{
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

    // Get all active accounts (COA sekarang global, tidak ada cooperative_id)
    $accounts = ChartOfAccount::where('is_active', true)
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

    // Get all accounts with transactions in the period (COA sekarang global, tidak ada cooperative_id)
    $allAccounts = ChartOfAccount::where('is_active', true)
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
        } elseif ($account->category === 'Pendapatan Non Operasional' || str_starts_with($account->code, '42')) {
          // Pendapatan Non Operasional: 4201-4205
          $otherIncome[] = $accountData;
        } else {
          $revenuesByUnit['Lainnya'][] = $accountData;
        }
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
        // Beban lain-lain: 5401
        $expensesData[] = $accountData;
      } elseif ($account->category === 'Beban Non Operasional' || str_starts_with($account->code, '7')) {
        // Beban non operasional atau akun dengan kode 7xxx
        $otherExpenses[] = $accountData;
      }
    }

    // Calculate totals
    $totalRevenue = collect($revenuesByUnit)->flatten(1)->sum('amount');
    $totalCOGS = collect($cogsByUnit)->flatten(1)->sum('amount');
    $totalExpenses = collect($expensesData)->sum('amount');
    $totalOtherIncome = collect($otherIncome)->sum('amount');
    $totalOtherExpenses = collect($otherExpenses)->sum('amount');

    $grossProfit = $totalRevenue - $totalCOGS;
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

    // Get assets
    $currentAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Lancar', null, $date);
    $fixedAssets = $this->getAccountsByCategory($cooperativeId, 'Aset Tetap', null, $date);

    // Get liabilities
    $currentLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Pendek', null, $date);
    $longTermLiabilities = $this->getAccountsByCategory($cooperativeId, 'Kewajiban Jk Panjang', null, $date);

    // Get equity
    $equity = $this->getAccountsByCategory($cooperativeId, 'Modal', null, $date);

    // Calculate totals
    $totalCurrentAssets = array_sum(array_column($currentAssets, 'amount'));
    $totalFixedAssets = array_sum(array_column($fixedAssets, 'amount'));
    $totalAssets = $totalCurrentAssets + $totalFixedAssets;

    $totalCurrentLiabilities = array_sum(array_column($currentLiabilities, 'amount'));
    $totalLongTermLiabilities = array_sum(array_column($longTermLiabilities, 'amount'));
    $totalLiabilities = $totalCurrentLiabilities + $totalLongTermLiabilities;

    $totalEquity = array_sum(array_column($equity, 'amount'));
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

    // COA sekarang global, tidak ada cooperative_id
    $account = ChartOfAccount::where('code', $accountCode)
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

    // Get cash account (111 - Kas)
    $cashAccount = ChartOfAccount::where('cooperative_id', $cooperativeId)
      ->where('code', '111')
      ->first();

    if (!$cashAccount) {
      throw new \Exception('Akun Kas (111) tidak ditemukan');
    }

    // Get beginning cash balance
    $beginningCash = $this->getAccountBalance($cooperativeId, $cashAccount->id, $startDate->copy()->subDay());
    $beginningCashBalance = $beginningCash['debit'] - $beginningCash['credit'];

    // Get cash flows by category
    $operatingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Operasional', $startDate, $endDate);
    $investingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Investasi', $startDate, $endDate);
    $financingCashFlow = $this->getCashFlowByCategory($cooperativeId, 'Pendanaan', $startDate, $endDate);

    $totalOperating = array_sum(array_column($operatingCashFlow, 'net_amount'));
    $totalInvesting = array_sum(array_column($investingCashFlow, 'net_amount'));
    $totalFinancing = array_sum(array_column($financingCashFlow, 'net_amount'));

    $netCashFlow = $totalOperating + $totalInvesting + $totalFinancing;
    $endingCashBalance = $beginningCashBalance + $netCashFlow;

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

    // Get all equity accounts (COA is now global, no cooperative_id filter)
    $equityAccounts = ChartOfAccount::where('account_type', 'equity')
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
  protected function getAccountBalance(int $cooperativeId, int $accountId, Carbon $date): array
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
   * @return array
   */
  protected function getAccountsByCategory(int $cooperativeId, string $category, ?Carbon $startDate, Carbon $endDate): array
  {
    $accounts = ChartOfAccount::where('cooperative_id', $cooperativeId)
      ->where('category', $category)
      ->active()
      ->ordered()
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

      // Skip zero balances
      if (abs($amount) < 0.01) {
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
    // Get Kas account (111)
    $kasAccount = ChartOfAccount::where('cooperative_id', $cooperativeId)
      ->where('code', '111')
      ->first();

    if (!$kasAccount) {
      return [];
    }

    // Get all journal entries that involve Kas and have the specified cash flow category
    $cashFlowItems = JournalEntryDetail::query()
      ->select([
        'chart_of_accounts.code as account_code',
        'chart_of_accounts.name as account_name',
        DB::raw('SUM(CASE
          WHEN kas_detail.debit_amount > 0 THEN kas_detail.debit_amount
          ELSE -kas_detail.credit_amount
        END) as net_amount'),
      ])
      ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
      ->join('chart_of_accounts', 'journal_entry_details.chart_of_account_id', '=', 'chart_of_accounts.id')
      // Self join to get Kas detail in the same journal entry
      ->join('journal_entry_details as kas_detail', function ($join) use ($kasAccount) {
        $join->on('journal_entry_details.journal_entry_id', '=', 'kas_detail.journal_entry_id')
          ->where('kas_detail.chart_of_account_id', '=', $kasAccount->id);
      })
      ->where('journal_entries.cooperative_id', $cooperativeId)
      ->where('journal_entries.status', 'posted')
      ->whereBetween('journal_entries.journal_date', [$startDate, $endDate])
      ->where('journal_entry_details.chart_of_account_id', '!=', $kasAccount->id) // Exclude Kas itself
      ->where('chart_of_accounts.cash_flow_category', $cashFlowCategory)
      ->groupBy('chart_of_accounts.code', 'chart_of_accounts.name')
      ->orderBy('chart_of_accounts.code')
      ->get()
      ->toArray();

    return $cashFlowItems;
  }
}
