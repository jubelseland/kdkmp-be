<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\FinancialReportService;
use App\Services\JournalEntryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Agregat', 'slug' => 'koperasi-uji-agregat', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->post = function (string $date, array $lines, string $status = 'posted'): JournalEntry {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id, 'journal_date' => $date, 'journal_type' => 'general',
            'status' => $status, 'description' => 'Uji', 'posted_at' => $status === 'posted' ? now() : null,
        ]);

        foreach ($lines as $code => [$debit, $credit]) {
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id,
                'chart_of_account_id' => ChartOfAccount::where('code', (string) $code)->value('id'),
                'debit_amount' => $debit, 'credit_amount' => $credit,
            ]);
        }

        return $journal;
    };
});

it('saldo agregat sama dengan saldo per akun dan mengabaikan jurnal draft', function (): void {
    ($this->post)('2026-01-10', ['1101' => [5_000_000, 0], '3101' => [0, 5_000_000]]);
    ($this->post)('2026-02-10', ['1101' => [0, 1_000_000], '5214' => [1_000_000, 0]]);
    ($this->post)('2026-02-11', ['1101' => [9_000_000, 0], '4205' => [0, 9_000_000]], 'draft');

    $service = new FinancialReportService;
    $date = Carbon::parse('2026-12-31');
    $balances = $service->getAccountBalancesUntil($this->cooperative->id, $date);

    foreach (['1101', '3101', '5214', '4205'] as $code) {
        $id = ChartOfAccount::where('code', $code)->value('id');

        expect($balances[$id] ?? ['debit' => 0.0, 'credit' => 0.0])
            ->toEqual($service->getAccountBalance($this->cooperative->id, $id, $date));
    }

    expect($balances)->not->toHaveKey(ChartOfAccount::where('code', '4205')->value('id'));
});

it('neraca saldo memakai jumlah query tetap berapa pun jumlah akunnya', function (): void {
    ($this->post)('2026-01-10', ['1101' => [5_000_000, 0], '3101' => [0, 5_000_000]]);

    DB::enableQueryLog();
    (new FinancialReportService)->getTrialBalance($this->cooperative->id, '2026-12-31');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThanOrEqual(3);
});

it('meringkas pendapatan usaha dari anggota dan non anggota', function (): void {
    ($this->post)('2026-03-01', ['1101' => [7_000_000, 0], '4101' => [0, 6_000_000], '4102' => [0, 1_000_000]]);
    ($this->post)('2026-03-02', ['1101' => [500_000, 0], '4109' => [0, 300_000], '4113' => [0, 200_000]]);
    ($this->post)('2026-03-03', ['1101' => [100_000, 0], '4205' => [0, 100_000]]);

    $summary = (new FinancialReportService)
        ->getIncomeStatement($this->cooperative->id, '2026-01-01', '2026-12-31')['member_summary'];

    expect($summary['member'])->toBe(6_500_000.0)
        ->and($summary['non_member'])->toBe(1_000_000.0)
        ->and($summary['member_percentage'])->toBe(86.67);
});

it('merender laporan hasil usaha dan hanya menampilkan ringkasan anggota bila ada datanya', function (): void {
    $render = fn (): string => view('filament.resources.income-statement-reports.components.income-statement-view', [
        'incomeStatement' => (new FinancialReportService)->getIncomeStatement($this->cooperative->id, '2026-01-01', '2026-12-31'),
        'startDate' => '2026-01-01',
        'endDate' => '2026-12-31',
    ])->render();

    // Hanya beban: laporan tampil tanpa ringkasan anggota.
    ($this->post)('2026-03-01', ['5214' => [100_000, 0], '1101' => [0, 100_000]]);
    expect($render())
        ->toContain('Detail Laporan Perhitungan Hasil Usaha')
        ->not->toContain('Pendapatan Usaha: Anggota dan Non Anggota')
        ->not->toContain('$memberSummary');

    $summary = [
        'member' => 300_000, 'non_member' => 100_000, 'member_percentage' => 75.0, 'undifferentiated' => 0,
    ];
    $statement = (new FinancialReportService)->getIncomeStatement($this->cooperative->id, '2026-01-01', '2026-12-31');

    expect(view('filament.resources.income-statement-reports.components.income-statement-view', [
        'incomeStatement' => [...$statement, 'member_summary' => $summary],
        'startDate' => '2026-01-01',
        'endDate' => '2026-12-31',
    ])->render())
        ->toContain('Pendapatan Usaha: Anggota dan Non Anggota')
        ->toContain('Rp 300.000')
        ->toContain('75,0%');
});

it('jurnal penutup memakai akun SHU dan ikhtisar milik koperasi bila ada', function (): void {
    foreach (['3106' => 'SHU Koperasi Ini', '3108' => 'Ikhtisar Koperasi Ini'] as $code => $name) {
        ChartOfAccount::create([
            'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name,
            'account_type' => 'equity', 'category' => 'Ekuitas', 'normal_balance' => 'credit',
            'cash_flow_category' => 'financing', 'level' => 1, 'is_active' => true, 'is_locked' => false,
        ]);
    }

    ($this->post)('2026-03-01', ['1101' => [2_000_000, 0], '4205' => [0, 2_000_000]]);

    $result = app(JournalEntryService::class)->generateClosingEntries($this->cooperative->id, '2026-01-01', '2026-12-31');

    $usedIds = collect($result['journals'])->flatMap(fn ($journal) => $journal->details->pluck('chart_of_account_id'))->unique();

    expect($usedIds)->toContain(ChartOfAccount::where('code', '3108')->where('cooperative_id', $this->cooperative->id)->value('id'))
        ->and($usedIds)->toContain(ChartOfAccount::where('code', '3106')->where('cooperative_id', $this->cooperative->id)->value('id'))
        ->and($usedIds)->not->toContain(ChartOfAccount::where('code', '3108')->whereNull('cooperative_id')->value('id'));
});

it('alur lengkap: transaksi, pajak, penutupan, lalu neraca seimbang dan SHU sama dengan laba bersih', function (): void {
    ($this->post)('2026-01-05', ['1101' => [10_000_000, 0], '3101' => [0, 10_000_000]]);
    ($this->post)('2026-03-01', ['1101' => [4_000_000, 0], '4101' => [0, 4_000_000]]);
    ($this->post)('2026-04-01', ['5214' => [1_000_000, 0], '1101' => [0, 1_000_000]]);
    ($this->post)('2026-12-30', ['5210' => [150_000, 0], '2110' => [0, 150_000]]);

    $reports = new FinancialReportService;
    $income = $reports->getIncomeStatement($this->cooperative->id, '2026-01-01', '2026-12-31');

    expect((float) $income['net_income'])->toBe(2_850_000.0);

    $service = app(JournalEntryService::class);
    $result = $service->generateClosingEntries($this->cooperative->id, '2026-01-01', '2026-12-31');

    foreach ($result['journals'] as $journal) {
        $service->post($journal->fresh());
    }

    $sheet = $reports->getBalanceSheet($this->cooperative->id, '2026-12-31');
    $shu = collect($sheet['equity']['equity_accounts'] ?? [])->firstWhere('account_code', '3106');

    expect($sheet['is_balanced'] ?? null)->toBeTrue()
        ->and((float) ($shu['amount'] ?? 0))->toBe(2_850_000.0)
        ->and((float) $sheet['equity']['total_equity'])->toBe(12_850_000.0);
});
