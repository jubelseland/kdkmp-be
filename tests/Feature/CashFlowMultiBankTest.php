<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\FinancialReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

function seedCashFlowCoopWithMultiBank(): array
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Multi Bank',
        'slug' => 'multi-bank-' . uniqid(),
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $cash = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1101',
        'name' => 'Kas',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'is_active' => true,
    ]);

    $bank = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1102',
        'name' => 'Bank',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'is_active' => true,
    ]);

    $bca = ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => '11021',
        'name' => 'Bank BCA',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'is_active' => true,
    ]);

    $expense = ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => '52099',
        'name' => 'Beban ATK',
        'account_type' => 'expense',
        'category' => 'Beban Operasional',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'operating',
        'is_active' => true,
    ]);

    $equity = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3199',
        'name' => 'Ekuitas Saldo Awal Test',
        'account_type' => 'equity',
        'category' => 'Ekuitas',
        'normal_balance' => 'credit',
        'cash_flow_category' => 'financing',
        'is_active' => true,
    ]);

    return compact('cooperative', 'cash', 'bank', 'bca', 'expense', 'equity');
}

it('menghitung saldo awal dan akhir dari semua akun setara kas termasuk sub rekening bank', function (): void {
    ['cooperative' => $cooperative, 'cash' => $cash, 'bca' => $bca, 'equity' => $equity] = seedCashFlowCoopWithMultiBank();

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
        'debit_amount' => 1_000_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $opening->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 5_000_000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $opening->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 6_000_000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $cashFlow = $service->getCashFlowStatement($cooperative->id, '2026-02-01', '2026-02-28');

    expect($cashFlow['beginning_cash_balance'])->toEqual(6_000_000.0)
        ->and($cashFlow['ending_cash_from_balance_sheet'])->toEqual(6_000_000.0)
        ->and($cashFlow['is_balanced'])->toBeTrue();
});

it('mencatat pembayaran dari sub rekening bank bca ke arus kas operasi', function (): void {
    ['cooperative' => $cooperative, 'bca' => $bca, 'expense' => $expense] = seedCashFlowCoopWithMultiBank();

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-03-10',
        'description' => 'Bayar ATK dari BCA',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $expense->id,
        'debit_amount' => 250_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 0,
        'credit_amount' => 250_000,
        'order' => 1,
    ]);

    $cashFlow = app(FinancialReportService::class)->getCashFlowStatement(
        $cooperative->id,
        '2026-03-01',
        '2026-03-31'
    );

    expect($cashFlow['operating_activities']['total'])->toEqual(-250_000.0)
        ->and($cashFlow['net_cash_flow'])->toEqual(-250_000.0);
});

it('menghitung widget arus kas skenario uji B1 sampai B5 per periode filter', function (): void {
    ['cooperative' => $cooperative, 'cash' => $cash, 'bank' => $bank, 'bca' => $bca, 'expense' => $expense, 'equity' => $equity] = seedCashFlowCoopWithMultiBank();

    $revenue = ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => '41099',
        'name' => 'Pendapatan Operasional Test',
        'account_type' => 'revenue',
        'category' => 'Pendapatan Operasional',
        'normal_balance' => 'credit',
        'cash_flow_category' => 'operating',
        'is_active' => true,
    ]);

    $fixedAsset = ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => '12099',
        'name' => 'Aset Tetap Test',
        'account_type' => 'asset',
        'category' => 'Aset Tetap',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'investing',
        'is_active' => true,
    ]);

    $opening = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-01-01',
        'description' => 'Saldo awal',
        'journal_type' => 'opening_balance',
        'status' => 'posted',
    ]);
    foreach ([[$cash, 1_000_000], [$bank, 2_000_000], [$bca, 3_000_000]] as [$account, $amount]) {
        JournalEntryDetail::create([
            'journal_entry_id' => $opening->id,
            'chart_of_account_id' => $account->id,
            'debit_amount' => $amount,
            'credit_amount' => 0,
            'order' => 0,
        ]);
    }
    JournalEntryDetail::create([
        'journal_entry_id' => $opening->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 6_000_000,
        'order' => 3,
    ]);

    $transfer = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-05',
        'description' => 'Transfer Bank ke BCA',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $transfer->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 2_000_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $transfer->id,
        'chart_of_account_id' => $bank->id,
        'debit_amount' => 0,
        'credit_amount' => 2_000_000,
        'order' => 1,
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
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $expenseJournal->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 0,
        'credit_amount' => 300_000,
        'order' => 1,
    ]);

    $revenueJournal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-15',
        'description' => 'Pendapatan operasional',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $revenueJournal->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 500_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $revenueJournal->id,
        'chart_of_account_id' => $revenue->id,
        'debit_amount' => 0,
        'credit_amount' => 500_000,
        'order' => 1,
    ]);

    $financingJournal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-20',
        'description' => 'Setoran simpanan',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $financingJournal->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 1_000_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $financingJournal->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 1_000_000,
        'order' => 1,
    ]);

    $investingJournal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-25',
        'description' => 'Beli aset tetap',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $investingJournal->id,
        'chart_of_account_id' => $fixedAsset->id,
        'debit_amount' => 800_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $investingJournal->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 0,
        'credit_amount' => 800_000,
        'order' => 1,
    ]);

    $service = app(FinancialReportService::class);

    $february = $service->getCashFlowStatement($cooperative->id, '2026-02-01', '2026-02-28');

    expect($february['beginning_cash_balance'])->toEqual(6_000_000.0)
        ->and($february['operating_activities']['total'])->toEqual(200_000.0)
        ->and($february['financing_activities']['total'])->toEqual(1_000_000.0)
        ->and($february['investing_activities']['total'])->toEqual(-800_000.0)
        ->and($february['net_cash_flow'])->toEqual(400_000.0)
        ->and($february['ending_cash_balance'])->toEqual(6_400_000.0)
        ->and($february['is_balanced'])->toBeTrue();

    $march = $service->getCashFlowStatement($cooperative->id, '2026-03-01', '2026-03-31');

    expect($march['beginning_cash_balance'])->toEqual(6_400_000.0)
        ->and($march['operating_activities']['total'])->toEqual(0.0)
        ->and($march['net_cash_flow'])->toEqual(0.0)
        ->and($march['ending_cash_balance'])->toEqual(6_400_000.0)
        ->and($march['is_balanced'])->toBeTrue();
});

it('tidak menghitung transfer antar rekening setara kas sebagai arus kas', function (): void {
    ['cooperative' => $cooperative, 'bank' => $bank, 'bca' => $bca] = seedCashFlowCoopWithMultiBank();

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-04-05',
        'description' => 'Pindah dana Bank ke BCA',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $bca->id,
        'debit_amount' => 3_000_000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $bank->id,
        'debit_amount' => 0,
        'credit_amount' => 3_000_000,
        'order' => 1,
    ]);

    $cashFlow = app(FinancialReportService::class)->getCashFlowStatement(
        $cooperative->id,
        '2026-04-01',
        '2026-04-30'
    );

    expect($cashFlow['operating_activities']['total'])->toEqual(0.0)
        ->and($cashFlow['investing_activities']['total'])->toEqual(0.0)
        ->and($cashFlow['financing_activities']['total'])->toEqual(0.0)
        ->and($cashFlow['net_cash_flow'])->toEqual(0.0);
});
