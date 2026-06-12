<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\SimkopdesFinancialAccount;
use App\Models\SimkopdesFinancialAccountMapping;
use App\Services\Simkopdes\SimkopdesFinancialReportPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function makeCoaForMapping(string $code, string $type, string $normal): ChartOfAccount
{
    return ChartOfAccount::create([
        'cooperative_id' => null,
        'code' => $code,
        'name' => "Akun {$code}",
        'account_type' => $type,
        'category' => 'Test',
        'normal_balance' => $normal,
        'cash_flow_category' => 'operating',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);
}

function postSimpleJournal(int $coopId, string $date, int $debitAccId, int $creditAccId, float $amount): void
{
    $journal = JournalEntry::create([
        'cooperative_id' => $coopId,
        'journal_date' => $date,
        'description' => 'Test',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debitAccId,
        'debit_amount' => $amount,
        'credit_amount' => 0,
    ]);
    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $creditAccId,
        'debit_amount' => 0,
        'credit_amount' => $amount,
    ]);
}

beforeEach(function (): void {
    config(['simkopdes.enabled' => true]);
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Mapping DB',
        'slug' => 'koperasi-mapping-db',
        'nik' => '6300000000999',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    // Template minimal di DB (mengaktifkan jalur DB, bukan fallback config).
    $this->kasAccount = SimkopdesFinancialAccount::create([
        'section' => 'bs',
        'account_code' => '1101',
        'account_name' => 'Kas dan Setara Kas',
        'is_amount' => true,
        'normal' => 'debit',
        'sort_order' => 1,
    ]);
    SimkopdesFinancialAccount::create([
        'section' => 'bs',
        'account_code' => '3101',
        'account_name' => 'Simpanan Pokok',
        'is_amount' => true,
        'normal' => 'credit',
        'sort_order' => 2,
    ]);
});

it('uses global db mapping to compute amounts', function (): void {
    $kas = makeCoaForMapping('1101', 'asset', 'debit');
    $simpanan = makeCoaForMapping('3101', 'equity', 'credit');

    SimkopdesFinancialAccountMapping::create([
        'simkopdes_financial_account_id' => $this->kasAccount->id,
        'cooperative_id' => null,
        'coa_code' => '1101',
    ]);
    SimkopdesFinancialAccountMapping::create([
        'simkopdes_financial_account_id' => SimkopdesFinancialAccount::where('account_code', '3101')->value('id'),
        'cooperative_id' => null,
        'coa_code' => '3101',
    ]);

    postSimpleJournal($this->cooperative->id, '2026-01-05', $kas->id, $simpanan->id, 250000);

    $payload = (new SimkopdesFinancialReportPayloadMapper)->financialReport(
        $this->cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

    $bs = collect($payload['laporan_keuangan_kdkmp']['laporan_posisi_keuangan_kdkmp'])->keyBy('account_code');

    expect($bs['1101']['amount'])->toBe(250000)
        ->and($bs['3101']['amount'])->toBe(250000);
});

it('prefers per-cooperative mapping override over global', function (): void {
    $kas = makeCoaForMapping('1101', 'asset', 'debit');
    $kasAlt = makeCoaForMapping('1102', 'asset', 'debit');
    $simpanan = makeCoaForMapping('3101', 'equity', 'credit');

    // Global memetakan ke 1101, override koperasi memetakan ke 1102.
    SimkopdesFinancialAccountMapping::create([
        'simkopdes_financial_account_id' => $this->kasAccount->id,
        'cooperative_id' => null,
        'coa_code' => '1101',
    ]);
    SimkopdesFinancialAccountMapping::create([
        'simkopdes_financial_account_id' => $this->kasAccount->id,
        'cooperative_id' => $this->cooperative->id,
        'coa_code' => '1102',
    ]);

    // Saldo hanya di 1102 (akun override).
    postSimpleJournal($this->cooperative->id, '2026-01-05', $kasAlt->id, $simpanan->id, 90000);
    // Saldo di 1101 (mapping global) tidak boleh ikut karena ada override.
    postSimpleJournal($this->cooperative->id, '2026-01-06', $kas->id, $simpanan->id, 5000);

    $payload = (new SimkopdesFinancialReportPayloadMapper)->financialReport(
        $this->cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

    $bs = collect($payload['laporan_keuangan_kdkmp']['laporan_posisi_keuangan_kdkmp'])->keyBy('account_code');

    expect($bs['1101']['amount'])->toBe(90000);
});
