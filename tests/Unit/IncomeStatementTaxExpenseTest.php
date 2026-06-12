<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\FinancialReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

function baseCoaAccounts(): array
{
    return [
        'cash' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '1101',
            'name' => 'Kas',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'category' => 'Aset Lancar',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'inventory' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '1111',
            'name' => 'Persediaan',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'category' => 'Aset Lancar',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'revenue' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '4102',
            'name' => 'Penjualan',
            'account_type' => 'revenue',
            'normal_balance' => 'credit',
            'category' => 'Pendapatan Operasional',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'cogs' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '5101',
            'name' => 'HPP',
            'account_type' => 'expense',
            'normal_balance' => 'debit',
            'category' => 'Harga Pokok Penjualan',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'expense' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '5211',
            'name' => 'Beban Promosi',
            'account_type' => 'expense',
            'normal_balance' => 'debit',
            'category' => 'Beban Operasional',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'tax_expense' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '5210',
            'name' => 'Beban Pajak',
            'account_type' => 'expense',
            'normal_balance' => 'debit',
            'category' => 'Beban Operasional',
            'is_active' => true,
            'is_locked' => false,
        ]),
        'tax_payable' => ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => '2110',
            'name' => 'Utang Pajak',
            'account_type' => 'liability',
            'normal_balance' => 'credit',
            'category' => 'Kewajiban Jk Pendek',
            'is_active' => true,
            'is_locked' => false,
        ]),
    ];
}

it('memakai estimasi pajak dari omset jika Beban Pajak belum ada jurnal', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi PHU Tax A',
        'slug' => 'koperasi-phu-tax-a',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $a = baseCoaAccounts();

    $journalRevenue = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Penjualan',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $a['cash']->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $a['revenue']->id,
        'debit_amount' => 0,
        'credit_amount' => 100000,
        'order' => 2,
    ]);

    $journalCogs = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'HPP',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $a['cogs']->id,
        'debit_amount' => 40000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $a['inventory']->id,
        'debit_amount' => 0,
        'credit_amount' => 40000,
        'order' => 2,
    ]);

    $journalExpense = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Beban',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $a['expense']->id,
        'debit_amount' => 10000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $a['cash']->id,
        'debit_amount' => 0,
        'credit_amount' => 10000,
        'order' => 2,
    ]);

    $phu = app(FinancialReportService::class)->getIncomeStatement($cooperative->id, '2025-01-01', '2025-12-31');

    expect($phu['income_before_tax'])->toBe(50000.0);
    expect($phu['tax_source'])->toBe('estimated');
    expect($phu['tax'])->toBe(500.0);
    expect($phu['net_income'])->toBe(49500.0);
});

it('memakai nominal Beban Pajak dari buku dan tidak menggandakan dengan estimasi omset', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi PHU Tax B',
        'slug' => 'koperasi-phu-tax-b',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $a = baseCoaAccounts();

    $journalRevenue = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Penjualan',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $a['cash']->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $a['revenue']->id,
        'debit_amount' => 0,
        'credit_amount' => 100000,
        'order' => 2,
    ]);

    $journalCogs = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'HPP',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $a['cogs']->id,
        'debit_amount' => 40000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCogs->id,
        'chart_of_account_id' => $a['inventory']->id,
        'debit_amount' => 0,
        'credit_amount' => 40000,
        'order' => 2,
    ]);

    $journalExpense = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Beban',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $a['expense']->id,
        'debit_amount' => 10000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalExpense->id,
        'chart_of_account_id' => $a['cash']->id,
        'debit_amount' => 0,
        'credit_amount' => 10000,
        'order' => 2,
    ]);

    $journalTax = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Akrual pajak',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalTax->id,
        'chart_of_account_id' => $a['tax_expense']->id,
        'debit_amount' => 360,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalTax->id,
        'chart_of_account_id' => $a['tax_payable']->id,
        'debit_amount' => 0,
        'credit_amount' => 360,
        'order' => 2,
    ]);

    $phu = app(FinancialReportService::class)->getIncomeStatement($cooperative->id, '2025-01-01', '2025-12-31');

    expect($phu['income_before_tax'])->toBe(50000.0);
    expect($phu['tax_source'])->toBe('booked');
    expect($phu['tax_expense_booked'])->toBe(360.0);
    expect($phu['tax'])->toBe(360.0);
    expect($phu['net_income'])->toBe(49640.0);
});
