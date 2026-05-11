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

it('hanya menghitung mutasi kas sekali per baris kas walau jurnal punya beberapa akun lawan ber-kategori arus kas', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi CF Dedup',
        'slug' => 'koperasi-cf-dedup',
        'village_id' => null,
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

    $receivable = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1107',
        'name' => 'Piutang Lainnya',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'operating',
        'category' => 'Aset Lancar',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $wajib = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3102',
        'name' => 'Simpanan Wajib',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'cash_flow_category' => 'financing',
        'category' => 'Ekuitas',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-07-02',
        'description' => 'simpanan wajib campuran piutang',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $cash->id,
        'debit_amount' => 1800000,
        'credit_amount' => 0,
        'order' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $receivable->id,
        'debit_amount' => 380000,
        'credit_amount' => 0,
        'order' => 1,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $wajib->id,
        'debit_amount' => 0,
        'credit_amount' => 2180000,
        'order' => 2,
    ]);

    $service = app(FinancialReportService::class);
    $cashFlow = $service->getCashFlowStatement($cooperative->id, '2026-01-01', '2026-12-31');

    expect($cashFlow['financing_activities']['total'])->toEqual(1800000.0);
    expect($cashFlow['operating_activities']['total'])->toEqual(0.0);
    expect($cashFlow['investing_activities']['total'])->toEqual(0.0);
});
