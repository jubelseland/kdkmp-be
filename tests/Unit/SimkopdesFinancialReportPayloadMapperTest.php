<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\Simkopdes\SimkopdesFinancialReportPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config(['simkopdes.enabled' => true]);

    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Laporan',
        'slug' => 'koperasi-laporan',
        'nik' => '6300000000220',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    $defs = [
        ['1101', 'Kas', 'asset', 'debit'],
        ['3101', 'Simpanan Pokok', 'equity', 'credit'],
        ['3106', 'Sisa Hasil Usaha', 'equity', 'credit'],
        ['4101', 'Penjualan Usaha Gerai pada Anggota', 'revenue', 'credit'],
        ['5101', 'Harga Pokok Penjualan Usaha Gerai', 'expense', 'debit'],
    ];

    $this->accounts = [];
    foreach ($defs as [$code, $name, $type, $normal]) {
        $this->accounts[$code] = ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => $code,
            'name' => $name,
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
});

function postJournalFixture(int $cooperativeId, string $date, array $debit, array $credit, string $type = 'general', string $status = 'posted'): JournalEntry
{
    $journal = JournalEntry::create([
        'cooperative_id' => $cooperativeId,
        'journal_date' => $date,
        'description' => 'Test journal',
        'journal_type' => $type,
        'status' => $status,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $debit['account_id'],
        'debit_amount' => $debit['amount'],
        'credit_amount' => 0,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $credit['account_id'],
        'debit_amount' => 0,
        'credit_amount' => $credit['amount'],
    ]);

    return $journal;
}

it('builds kdkmp financial report with correct balances', function (): void {
    $a = $this->accounts;
    $coopId = $this->cooperative->id;

    // Saldo awal kas vs simpanan pokok (BS)
    postJournalFixture($coopId, '2026-01-02', ['account_id' => $a['1101']->id, 'amount' => 500000], ['account_id' => $a['3101']->id, 'amount' => 500000]);
    // Penjualan tunai (revenue, IS)
    postJournalFixture($coopId, '2026-02-10', ['account_id' => $a['1101']->id, 'amount' => 50000], ['account_id' => $a['4101']->id, 'amount' => 50000]);
    // HPP dibayar tunai (expense, IS)
    postJournalFixture($coopId, '2026-03-05', ['account_id' => $a['5101']->id, 'amount' => 20000], ['account_id' => $a['1101']->id, 'amount' => 20000]);

    // Di luar periode -> harus diabaikan
    postJournalFixture($coopId, '2026-04-01', ['account_id' => $a['1101']->id, 'amount' => 100000], ['account_id' => $a['4101']->id, 'amount' => 100000]);
    // Draft -> diabaikan
    postJournalFixture($coopId, '2026-02-15', ['account_id' => $a['1101']->id, 'amount' => 999], ['account_id' => $a['4101']->id, 'amount' => 999], 'general', 'draft');
    // Jurnal closing -> masuk BS (SHU) tapi DIKECUALIKAN dari laba rugi
    postJournalFixture($coopId, '2026-03-31', ['account_id' => $a['4101']->id, 'amount' => 50000], ['account_id' => $a['3106']->id, 'amount' => 50000], 'closing');

    $payload = (new SimkopdesFinancialReportPayloadMapper)->financialReport(
        $this->cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

    expect($payload['nikop'])->toBe('6300000000220')
        ->and($payload['periode_transaksi_mulai'])->toBe('2026-01-01')
        ->and($payload['periode_transaksi_akhir'])->toBe('2026-03-31')
        ->and($payload['laporan_keuangan_sakep']['laporan_posisi_keuangan_sakep'])->toBe([])
        ->and($payload['laporan_keuangan_emkm']['laporan_laba_rugi_emkm'])->toBe([]);

    $bs = collect($payload['laporan_keuangan_kdkmp']['laporan_posisi_keuangan_kdkmp'])->keyBy('account_code');
    $is = collect($payload['laporan_keuangan_kdkmp']['laporan_laba_rugi_kdkmp'])->keyBy('account_code');

    // BS kumulatif s.d. 31 Mar
    expect($bs['1101']['amount'])->toBe(530000)   // 500000 + 50000 - 20000
        ->and($bs['3101']['amount'])->toBe(500000)
        ->and($bs['3106']['amount'])->toBe(50000); // dari jurnal closing

    // Header tanpa amount
    expect($bs['1000'])->not->toHaveKey('amount')
        ->and($bs['1000']['account_name'])->toBe('ASET');

    // IS mutasi periode, closing dikecualikan
    expect($is['4111']['amount'])->toBe(50000)   // penjualan, closing tidak mengurangi
        ->and($is['4113']['amount'])->toBe(20000); // HPP
});

it('rolls up custom sub-accounts into the mapped parent code', function (): void {
    $a = $this->accounts;
    $coopId = $this->cooperative->id;

    // Sub-akun kustom koperasi: "Bank BCA" turunan dari "1101 Kas"
    $bankBca = ChartOfAccount::create([
        'cooperative_id' => $coopId,
        'code' => '1101.1',
        'name' => 'Bank BCA',
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'cash_flow_category' => 'cash_equivalent',
        'parent_id' => $a['1101']->id,
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    // Saldo di akun induk langsung
    postJournalFixture($coopId, '2026-01-05', ['account_id' => $a['1101']->id, 'amount' => 100000], ['account_id' => $a['3101']->id, 'amount' => 100000]);
    // Saldo di sub-akun kustom
    postJournalFixture($coopId, '2026-01-06', ['account_id' => $bankBca->id, 'amount' => 75000], ['account_id' => $a['3101']->id, 'amount' => 75000]);

    $payload = (new SimkopdesFinancialReportPayloadMapper)->financialReport(
        $this->cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

    $bs = collect($payload['laporan_keuangan_kdkmp']['laporan_posisi_keuangan_kdkmp'])->keyBy('account_code');

    // 100000 (induk) + 75000 (sub-akun) ikut ke baris "Kas dan Setara Kas"
    expect($bs['1101']['amount'])->toBe(175000)
        ->and($bs['3101']['amount'])->toBe(175000);
});

it('returns null when cooperative has no nikop', function (): void {
    $coop = Cooperative::create([
        'name' => 'Tanpa NIKOP',
        'slug' => 'tanpa-nikop',
        'nik' => null,
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    expect((new SimkopdesFinancialReportPayloadMapper)->financialReport(
        $coop,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    ))->toBeNull();
});
