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

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

it('returns signed ending balance in general ledger', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Buku Besar',
        'slug' => 'koperasi-test-buku-besar',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $capital = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $depreciationExpense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5216',
        'name' => 'Beban Penyusutan Peralatan dan Inventaris',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $depreciationExpense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5216',
        'name' => 'Beban Penyusutan Peralatan dan Inventaris',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $depreciationExpense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5216',
        'name' => 'Beban Penyusutan Peralatan dan Inventaris',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $receivable = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1201',
        'name' => 'Piutang',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal1 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penerimaan Simpanan Wajib',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 200000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $capital->id,
        'debit_amount' => 0,
        'credit_amount' => 200000,
        'order' => 2,
    ]);

    $journal2 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penerimaan Simpanan Pokok',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 300000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $capital->id,
        'debit_amount' => 0,
        'credit_amount' => 300000,
        'order' => 2,
    ]);

    $journal3 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penyaluran Pinjaman',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $receivable->id,
        'debit_amount' => 1000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 1000000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $ledger = $service->getGeneralLedger($cooperative->id, '1101', '2025-01-01', '2025-12-31');

    expect($ledger['ending_balance'])->toBe(-500000.0);
    expect($ledger['transactions'])->toHaveCount(3);
    expect($ledger['transactions'][2]['balance'])->toBe(-500000.0);
});

it('keeps balance sheet totals balanced when asset account is negative', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test LPK',
        'slug' => 'koperasi-test-lpk',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $receivable = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1201',
        'name' => 'Piutang',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $equity = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal1 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Simpanan wajib',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 200000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 200000,
        'order' => 2,
    ]);

    $journal2 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Simpanan pokok',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 300000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 300000,
        'order' => 2,
    ]);

    $journal3 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penyaluran pinjaman',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $receivable->id,
        'debit_amount' => 1000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 1000000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $balanceSheet = $service->getBalanceSheet($cooperative->id, '2025-12-31');

    expect($balanceSheet['assets']['total_assets'])->toBe(500000.0);
    expect($balanceSheet['equity']['total_equity'])->toBe(500000.0);
    expect($balanceSheet['is_balanced'])->toBeTrue();
});

it('calculates cash flow statement using normalized category values', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Arus Kas',
        'slug' => 'koperasi-test-arus-kas',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $savingMandatory = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '312',
        'name' => 'Simpanan Wajib',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'cash_flow_category' => 'financing',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $savingPrincipal = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '311',
        'name' => 'Simpanan Pokok',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'cash_flow_category' => 'financing',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $receivable = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '112',
        'name' => 'Piutang Usaha',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'operating',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal1 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penerimaan Simp Wajib Juli 2025',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 200000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal1->id,
        'chart_of_account_id' => $savingMandatory->id,
        'debit_amount' => 0,
        'credit_amount' => 200000,
        'order' => 2,
    ]);

    $journal2 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penerimaan Simp Pokok Juli 2025',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 300000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal2->id,
        'chart_of_account_id' => $savingPrincipal->id,
        'debit_amount' => 0,
        'credit_amount' => 300000,
        'order' => 2,
    ]);

    $journal3 = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Penyaluran Pinjaman Anggota Juli 2025',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $receivable->id,
        'debit_amount' => 1000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal3->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 1000000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $cashFlow = $service->getCashFlowStatement($cooperative->id, '2025-01-01', '2025-12-31');

    expect($cashFlow['operating_activities']['total'])->toBe(-1000000.0);
    expect($cashFlow['financing_activities']['total'])->toBe(500000.0);
    expect($cashFlow['net_cash_flow'])->toBe(-500000.0);
});

it('keeps balance sheet balanced across year boundary with unclosed shu carry forward', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Carry SHU',
        'slug' => 'koperasi-test-carry-shu',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $capital = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 2,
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
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $revenue = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '4109',
        'name' => 'Pendapatan Jasa Pinjaman Anggota',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'category' => 'Pendapatan Operasional',
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journalCapital = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Setoran modal',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCapital->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 500000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalCapital->id,
        'chart_of_account_id' => $capital->id,
        'debit_amount' => 0,
        'credit_amount' => 500000,
        'order' => 2,
    ]);

    $journalRevenue = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-08-01',
        'description' => 'Pendapatan jasa pinjaman',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 10000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journalRevenue->id,
        'chart_of_account_id' => $revenue->id,
        'debit_amount' => 0,
        'credit_amount' => 10000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $balanceSheet2026 = $service->getBalanceSheet($cooperative->id, '2026-05-07');

    expect($balanceSheet2026['assets']['total_assets'])->toBe(510000.0);
    expect($balanceSheet2026['equity']['total_equity'])->toBe(510000.0);
    expect($balanceSheet2026['is_balanced'])->toBeTrue();
});

it('includes aset tak berwujud in balance sheet totals', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Aset Tak Berwujud',
        'slug' => 'koperasi-test-aset-tak-berwujud',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $intangibleAsset = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1301',
        'name' => 'Aset Tak Berwujud',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Tak Berwujud',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $capital = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Pengakuan aset tak berwujud',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 100000,
        'credit_amount' => 0,
        'order' => 1,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $intangibleAsset->id,
        'debit_amount' => 50000,
        'credit_amount' => 0,
        'order' => 2,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $capital->id,
        'debit_amount' => 0,
        'credit_amount' => 150000,
        'order' => 3,
    ]);

    $service = app(FinancialReportService::class);
    $balanceSheet = $service->getBalanceSheet($cooperative->id, '2025-12-31');

    expect($balanceSheet['assets']['total_current_assets'])->toBe(100000.0);
    expect($balanceSheet['assets']['total_intangible_assets'])->toBe(50000.0);
    expect($balanceSheet['assets']['total_assets'])->toBe(150000.0);
    expect($balanceSheet['is_balanced'])->toBeTrue();
});

it('keeps balance sheet balanced when intangible asset has accumulated amortization', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Amortisasi',
        'slug' => 'koperasi-test-amortisasi',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $intangibleAsset = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1301',
        'name' => 'Aset Tak Berwujud',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Tak Berwujud',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $accumulatedAmortization = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1302',
        'name' => 'Akumulasi Amortisasi Aset Tak Berwujud',
        'account_type' => 'asset',
        'normal_balance' => 'credit',
        'category' => 'Aset Tak Berwujud',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $hibah = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3103',
        'name' => 'Hibah',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 3,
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
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $amortizationExpense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5221',
        'name' => 'Beban Amortisasi Aset Tak Berwujud',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $recognition = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-01',
        'description' => 'Pengakuan aset tak berwujud dari hibah',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $recognition->id,
        'chart_of_account_id' => $intangibleAsset->id,
        'debit_amount' => 2_500_000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $recognition->id,
        'chart_of_account_id' => $hibah->id,
        'debit_amount' => 0,
        'credit_amount' => 2_500_000,
        'order' => 2,
    ]);

    $amortization = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-24',
        'description' => 'Amortisasi aset tak berwujud',
        'journal_type' => 'adjusting',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $amortization->id,
        'chart_of_account_id' => $amortizationExpense->id,
        'debit_amount' => 250_000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $amortization->id,
        'chart_of_account_id' => $accumulatedAmortization->id,
        'debit_amount' => 0,
        'credit_amount' => 250_000,
        'order' => 2,
    ]);

    $balanceSheet = app(FinancialReportService::class)->getBalanceSheet($cooperative->id, '2026-05-24');

    expect($balanceSheet['assets']['total_intangible_assets'])->toBe(2_250_000.0)
        ->and(collect($balanceSheet['assets']['intangible_assets'])->firstWhere('account_code', '1301')['net_amount'])->toBe(2_250_000.0)
        ->and($balanceSheet['equity']['total_equity'])->toBe(2_250_000.0)
        ->and($balanceSheet['is_balanced'])->toBeTrue();
});

it('does not duplicate accumulated depreciation across fixed asset rows', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test Penyusutan',
        'slug' => 'koperasi-test-penyusutan',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $equipment = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1201',
        'name' => 'Peralatan dan Inventaris',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Tetap',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $accDepEquipment = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1202',
        'name' => 'Akumulasi Penyusutan Peralatan dan Inventaris',
        'account_type' => 'asset',
        'normal_balance' => 'credit',
        'category' => 'Aset Tetap',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $machine = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1203',
        'name' => 'Mesin',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Tetap',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $capital = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3101',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $depreciationExpense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5216',
        'name' => 'Beban Penyusutan Peralatan dan Inventaris',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-07-31',
        'description' => 'Pengakuan aset tetap',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $equipment->id,
        'debit_amount' => 15000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $machine->id,
        'debit_amount' => 20000,
        'credit_amount' => 0,
        'order' => 2,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $capital->id,
        'debit_amount' => 0,
        'credit_amount' => 35000,
        'order' => 3,
    ]);

    $depreciationJournal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2025-08-31',
        'description' => 'Penyusutan inventaris',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $depreciationJournal->id,
        'chart_of_account_id' => $depreciationExpense->id,
        'debit_amount' => 3000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $depreciationJournal->id,
        'chart_of_account_id' => $accDepEquipment->id,
        'debit_amount' => 0,
        'credit_amount' => 3000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $balanceSheet = $service->getBalanceSheet($cooperative->id, '2025-12-31');
    $fixedAssets = $balanceSheet['assets']['fixed_assets'];

    expect(collect($fixedAssets)->pluck('account_code')->all())->not->toContain('1202');
    expect(collect($fixedAssets)->where('depreciation_amount', '>', 0)->count())->toBe(1);
});

it('shows negative unclosed shu as signed amount on balance sheet equity', function () {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Test SHU Negatif',
        'slug' => 'koperasi-test-shu-negatif',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $hibah = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3103',
        'name' => 'Hibah',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 2,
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
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $expense = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '5201',
        'name' => 'Beban Operasional',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'category' => 'Beban Operasional',
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $opening = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-01-01',
        'description' => 'Saldo awal',
        'journal_type' => 'opening_balance',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $opening->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 6_000_000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $opening->id,
        'chart_of_account_id' => $hibah->id,
        'debit_amount' => 0,
        'credit_amount' => 6_000_000,
        'order' => 2,
    ]);

    $expenseJournal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-10',
        'description' => 'Beban operasional',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $expenseJournal->id,
        'chart_of_account_id' => $expense->id,
        'debit_amount' => 300_000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $expenseJournal->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 0,
        'credit_amount' => 300_000,
        'order' => 2,
    ]);

    $balanceSheet = app(FinancialReportService::class)->getBalanceSheet($cooperative->id, '2026-02-28');

    $shu = collect($balanceSheet['equity']['equity_accounts'])->firstWhere('account_code', '3106');
    $hibahRow = collect($balanceSheet['equity']['equity_accounts'])->firstWhere('account_code', '3103');

    expect($hibahRow['amount'])->toBe(6_000_000.0);
    $currentYearShu = collect($balanceSheet['equity']['equity_accounts'])->firstWhere('account_name', FinancialReportService::CURRENT_YEAR_SHU_LABEL);

    expect($shu['amount'])->toBe(0.0);
    expect($currentYearShu['amount'])->toBe(-300_000.0);
    expect($balanceSheet['equity']['total_equity'])->toBe(5_700_000.0);
    expect($balanceSheet['is_balanced'])->toBeTrue();
});
