<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\FinancialReportService;
use App\Services\JournalEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('does not include cogs accounts in expense closing journal', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Closing Test',
        'slug' => 'koperasi-closing-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $ikhtisar = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3108',
        'name' => 'Ikhtisar Hasil Usaha',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $shu = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3106',
        'name' => 'Sisa Hasil Usaha',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $revenue = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '4102',
        'name' => 'Penjualan',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'category' => 'Pendapatan Operasional',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $cogs = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5101',
        'name' => 'HPP',
        // Simulasi data yang sering jadi sumber bug: HPP diset expense.
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Harga Pokok Penjualan',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $expense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5211',
        'name' => 'Beban Promosi',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $inventory = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1111',
        'name' => 'Persediaan',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'is_active' => true,
        'is_locked' => false,
    ]);

    // Pendapatan: Cr 100.000
    $journalRevenue = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Penjualan',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $revenue->id,
        'debit_amount' => 0,
        'credit_amount' => 100000,
        'order' => 2,
    ]);

    // HPP: Dr 40.000
    $journalCogs = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'HPP',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $cogs->id,
        'debit_amount' => 40000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $inventory->id,
        'debit_amount' => 0,
        'credit_amount' => 40000,
        'order' => 2,
    ]);

    // Beban: Dr 10.000
    $journalExpense = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Beban',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $expense->id,
        'debit_amount' => 10000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 10000,
        'order' => 2,
    ]);

    $result = app(JournalEntryService::class)->generateClosingEntries(
        $cooperative->id,
        '2025-01-01',
        '2025-12-31'
    );

    expect($result['total_revenue'])->toBe(100000.0);
    expect($result['total_cogs'])->toBe(40000.0);
    expect($result['total_expense'])->toBe(10000.0);
    expect($result['shu_amount'])->toBe(50000.0);

    $expenseClosingJournal = collect($result['journals'])
        ->first(fn (JournalEntry $journal): bool => str_contains($journal->description, 'Penutupan Akun Beban'));

    expect($expenseClosingJournal)->not->toBeNull();

    $expenseClosingAccountCodes = $expenseClosingJournal->details()
        ->with('chartOfAccount:id,code')
        ->get()
        ->pluck('chartOfAccount.code')
        ->filter()
        ->values()
        ->all();

    expect($expenseClosingAccountCodes)->toContain('3108');
    expect($expenseClosingAccountCodes)->toContain('5211');
    expect($expenseClosingAccountCodes)->not->toContain('5101');
});

it('keeps PHU totals visible after closing entries are posted', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi PHU Closing Test',
        'slug' => 'koperasi-phu-closing-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3108',
        'name' => 'Ikhtisar Hasil Usaha',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'is_active' => true,
        'is_locked' => false,
    ]);

    ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3106',
        'name' => 'Sisa Hasil Usaha',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $inventory = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1111',
        'name' => 'Persediaan',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $revenue = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '4102',
        'name' => 'Penjualan',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'category' => 'Pendapatan Operasional',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $cogs = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5101',
        'name' => 'HPP',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Harga Pokok Penjualan',
        'is_active' => true,
        'is_locked' => false,
    ]);

    $expense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5211',
        'name' => 'Beban Promosi',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'is_active' => true,
        'is_locked' => false,
    ]);

    // Revenue 100.000
    $journalRevenue = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Penjualan',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $revenue->id,
        'debit_amount' => 0,
        'credit_amount' => 100000,
        'order' => 2,
    ]);

    // COGS 40.000
    $journalCogs = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'HPP',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $cogs->id,
        'debit_amount' => 40000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $inventory->id,
        'debit_amount' => 0,
        'credit_amount' => 40000,
        'order' => 2,
    ]);

    // Expense 10.000
    $journalExpense = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Beban',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $expense->id,
        'debit_amount' => 10000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 10000,
        'order' => 2,
    ]);

    $journalService = app(JournalEntryService::class);
    $closing = $journalService->generateClosingEntries($cooperative->id, '2025-01-01', '2025-12-31');

    foreach ($closing['journals'] as $closingJournal) {
        $closingJournal->status = 'posted';
        $closingJournal->save();
    }

    $incomeStatement = app(FinancialReportService::class)
        ->getIncomeStatement($cooperative->id, '2025-01-01', '2025-12-31');

    expect($incomeStatement['total_revenue'])->toBe(100000.0);
    expect($incomeStatement['total_cogs'])->toBe(40000.0);
    expect($incomeStatement['total_expenses'])->toBe(10000.0);
    expect($incomeStatement['income_before_tax'])->toBe(50000.0);
    expect($incomeStatement['tax'])->toBe(500.0);
    expect($incomeStatement['net_income'])->toBe(49500.0);
});
