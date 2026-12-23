<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ShuPeriod;
use App\Services\ShuJournalService;
use App\Support\AccountCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji COA', 'slug' => 'koperasi-uji-coa', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);
});

it('menyediakan akun utang SHU anggota serta pendapatan denda dan provisi pinjaman', function (): void {
    $codes = ChartOfAccount::whereIn('code', [
        AccountCodes::UTANG_SHU_ANGGOTA, AccountCodes::PENDAPATAN_DENDA_PINJAMAN, AccountCodes::PENDAPATAN_PROVISI_PINJAMAN,
    ])->pluck('normal_balance', 'code')->all();

    expect($codes)->toBe(['2117' => 'credit', '4112' => 'credit', '4113' => 'credit']);
});

it('mengklasifikasikan utang usaha dan pajak sebagai arus kas operasi', function (): void {
    $categories = ChartOfAccount::whereIn('code', ['2102', '2103', '2106', '2108', '2109', '2110'])
        ->pluck('cash_flow_category')->unique()->all();

    expect($categories)->toBe(['operating']);
});

it('mengenali akun kontra dari saldo normalnya', function (): void {
    expect(ChartOfAccount::where('code', '1110')->first()->isContra())->toBeTrue()
        ->and(ChartOfAccount::where('code', '1101')->first()->isContra())->toBeFalse()
        ->and(ChartOfAccount::where('code', '4109')->first()->isContra())->toBeFalse();
});

it('tidak membolehkan akun yang sudah dipakai jurnal dihapus', function (): void {
    $account = ChartOfAccount::where('code', '4113')->first();

    expect($account->canBeDeleted())->toBeTrue();

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-01-01',
        'journal_type' => 'general', 'status' => 'draft', 'description' => 'Uji',
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id, 'chart_of_account_id' => $account->id,
        'debit_amount' => 0, 'credit_amount' => 1000,
    ]);

    expect($account->fresh()->canBeDeleted())->toBeFalse();
});

it('memakai 2117 untuk jurnal pembagian baru dan 2114 bila jurnal lama sudah mengkredit 2114', function (): void {
    $period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_amount' => 1000, 'status' => 'distributed',
    ]);

    expect(ShuJournalService::payableAccountCodeForPeriod($period))->toBe('2117');

    $legacy = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => '2026-12-31', 'journal_type' => 'general',
        'status' => 'posted', 'description' => 'Pembagian SHU lama',
        'reference_type' => ShuPeriod::class, 'reference_id' => $period->id,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $legacy->id, 'chart_of_account_id' => ChartOfAccount::where('code', '2114')->value('id'),
        'debit_amount' => 0, 'credit_amount' => 1000,
    ]);

    expect(ShuJournalService::payableAccountCodeForPeriod($period))->toBe('2114');
});

it('migrasi menambal COA yang sudah ada tanpa menggandakan akun', function (): void {
    ChartOfAccount::whereIn('code', ['2117', '4112', '4113'])->forceDelete();
    ChartOfAccount::where('code', '2102')->update(['cash_flow_category' => 'financing']);

    $migration = require database_path('migrations/2026_12_20_090000_add_shu_payable_and_loan_income_accounts.php');
    $migration->up();
    $migration->up();

    expect(ChartOfAccount::whereIn('code', ['2117', '4112', '4113'])->count())->toBe(3)
        ->and(ChartOfAccount::where('code', '2102')->value('cash_flow_category'))->toBe('operating');
});
