<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\FinancialReportService;
use App\Services\OpeningBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Test',
        'slug' => 'koperasi-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->otherCooperative = Cooperative::create([
        'name' => 'Koperasi Lain',
        'slug' => 'koperasi-lain',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->service = new OpeningBalanceService(app(FinancialReportService::class));
});

it('throws exception when no balance sheet accounts exist', function () {
    expect(fn () => $this->service->generateOpeningBalanceFromPreviousYear(
        $this->cooperative->id,
        2026
    ))->toThrow(Exception::class, 'Tidak ada akun Balance Sheet');
});

it('generates opening balance only from cooperative own COA', function () {
    // Global COA (cooperative_id = null)
    $globalCoa = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1-0001',
        'name' => 'Kas Global',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    // COA milik koperasi ini
    $ownCoa = ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'code' => '1-0002',
        'name' => 'Kas Koperasi',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'is_locked' => false,
    ]);

    // COA milik koperasi lain — TIDAK boleh ikut
    $otherCoa = ChartOfAccount::create([
        'cooperative_id' => $this->otherCooperative->id,
        'code' => '1-0003',
        'name' => 'Kas Koperasi Lain',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'is_locked' => false,
    ]);

    // Buat jurnal di tahun 2025 agar saldo akhir tidak nol
    $equity = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '3-0001',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => '2025-06-01',
        'description' => 'Transaksi test',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $ownCoa->id,
        'debit_amount' => 5000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $equity->id,
        'debit_amount' => 0,
        'credit_amount' => 5000000,
        'order' => 2,
    ]);

    $openingJournal = $this->service->generateOpeningBalanceFromPreviousYear(
        $this->cooperative->id,
        2026
    );

    expect($openingJournal)->toBeInstanceOf(JournalEntry::class);
    expect($openingJournal->journal_type)->toBe('opening_balance');
    expect($openingJournal->status)->toBe('draft');
    expect($openingJournal->journal_date->format('Y-m-d'))->toBe('2026-01-01');

    // Detail jurnal tidak boleh mengandung COA koperasi lain
    $usedAccountIds = $openingJournal->details->pluck('chart_of_account_id')->toArray();
    expect($usedAccountIds)->not->toContain($otherCoa->id);
});

it('throws exception if opening balance already posted for same date', function () {
    $coa = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1-0001',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => '2026-01-01',
        'description' => 'Saldo Awal existing',
        'journal_type' => 'opening_balance',
        'status' => 'posted',
    ]);

    expect(fn () => $this->service->generateOpeningBalanceFromPreviousYear(
        $this->cooperative->id,
        2026
    ))->toThrow(Exception::class, 'Saldo awal untuk tanggal');
});

it('returns previous year ending balances only for correct cooperative', function () {
    $globalCoa = ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => '1-0001',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Transaksi akhir tahun',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $globalCoa->id,
        'debit_amount' => 3000000,
        'credit_amount' => 0,
        'order' => 1,
    ]);

    // Jurnal dari koperasi lain — tidak boleh mempengaruhi saldo
    $journalOther = JournalEntry::create([
        'cooperative_id' => $this->otherCooperative->id,
        'journal_date' => '2025-12-31',
        'description' => 'Jurnal koperasi lain',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journalOther->id,
        'chart_of_account_id' => $globalCoa->id,
        'debit_amount' => 9999999,
        'credit_amount' => 0,
        'order' => 1,
    ]);

    $result = $this->service->getPreviousYearEndingBalances($this->cooperative->id, 2026);

    expect($result['previous_year'])->toBe(2025);
    expect($result['accounts'])->toHaveCount(1);
    expect($result['accounts'][0]['debit_amount'])->toBe(3000000.0);
});
