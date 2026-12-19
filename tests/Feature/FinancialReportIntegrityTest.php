<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\EquityStatementReport;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\User;
use App\Services\FinancialReportService;
use App\Services\JournalEntryService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Laporan',
        'slug' => 'koperasi-uji-laporan',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
});

/**
 * Buat jurnal berstatus posted dari pasangan kode akun => [debit, kredit].
 *
 * @param  array<string, array{0: float|int, 1: float|int}>  $lines
 */
function postedJournal(int $cooperativeId, string $date, array $lines, string $type = 'general'): JournalEntry
{
    $journal = JournalEntry::create([
        'cooperative_id' => $cooperativeId,
        'journal_date' => $date,
        'description' => 'Jurnal uji',
        'journal_type' => $type,
        'status' => 'posted',
        'posted_at' => now(),
    ]);

    $order = 0;

    foreach ($lines as $code => [$debit, $credit]) {
        JournalEntryDetail::create([
            'journal_entry_id' => $journal->id,
            'chart_of_account_id' => ChartOfAccount::where('code', $code)->value('id'),
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'order' => $order++,
        ]);
    }

    return $journal;
}

it('membuat jurnal asli tetap terhitung dan pembaliknya langsung diposting', function (): void {
    $original = postedJournal($this->cooperative->id, '2026-02-10', [
        '1101' => [100_000, 0],
        '4205' => [0, 100_000],
    ]);

    $reversal = app(JournalEntryService::class)->reverse($original->fresh(), 'Salah input');

    $original->refresh();

    expect($original->status)->toBe('posted')
        ->and($original->reversed_at)->not->toBeNull()
        ->and($original->canBeReversed())->toBeFalse()
        ->and($reversal->status)->toBe('posted')
        ->and($reversal->posted_at)->not->toBeNull();

    $reports = app(FinancialReportService::class);
    $trialBalance = $reports->getTrialBalance($this->cooperative->id, '2026-02-28');
    $incomeStatement = $reports->getIncomeStatement($this->cooperative->id, '2026-01-01', '2026-02-28');

    expect($trialBalance['accounts'])->toBe([])
        ->and((float) $incomeStatement['total_revenue'])->toBe(0.0);
});

it('menolak membalik jurnal yang sudah pernah dibalik', function (): void {
    $original = postedJournal($this->cooperative->id, '2026-02-10', [
        '1101' => [100_000, 0],
        '4205' => [0, 100_000],
    ]);

    $service = app(JournalEntryService::class);
    $service->reverse($original->fresh());

    expect(fn () => $service->reverse($original->fresh()))->toThrow(Exception::class);
});

it('menyajikan akun penyisihan sebagai pengurang aset sehingga neraca seimbang', function (): void {
    postedJournal($this->cooperative->id, '2026-01-05', [
        '1101' => [10_000_000, 0],
        '3101' => [0, 10_000_000],
    ]);
    postedJournal($this->cooperative->id, '2026-01-10', [
        '1109' => [5_000_000, 0],
        '1101' => [0, 5_000_000],
    ]);
    postedJournal($this->cooperative->id, '2026-01-31', [
        '5214' => [1_000_000, 0],
        '1110' => [0, 1_000_000],
    ], 'adjusting');

    $balanceSheet = app(FinancialReportService::class)->getBalanceSheet($this->cooperative->id, '2026-01-31');

    $provision = collect($balanceSheet['assets']['current_assets'])->firstWhere('account_code', '1110');

    expect((float) $provision['amount'])->toBe(-1_000_000.0)
        ->and((float) $balanceSheet['assets']['total_assets'])->toBe(9_000_000.0)
        ->and((float) $balanceSheet['equity']['total_equity'])->toBe(9_000_000.0)
        ->and($balanceSheet['is_balanced'])->toBeTrue();
});

it('menampilkan SHU tahun berjalan di samping SHU tahun lalu yang belum dibagi', function (): void {
    postedJournal($this->cooperative->id, '2025-06-01', [
        '1101' => [5_000_000, 0],
        '4205' => [0, 5_000_000],
    ]);

    $closing = app(JournalEntryService::class)->generateClosingEntries($this->cooperative->id, '2025-01-01', '2025-12-31');

    foreach ($closing['journals'] as $journal) {
        $journal->update(['status' => 'posted', 'posted_at' => now()]);
    }

    postedJournal($this->cooperative->id, '2026-02-01', [
        '1101' => [1_000_000, 0],
        '4205' => [0, 1_000_000],
    ]);

    $reports = app(FinancialReportService::class);
    $balanceSheet = $reports->getBalanceSheet($this->cooperative->id, '2026-02-28');
    $equity = collect($balanceSheet['equity']['equity_accounts']);

    expect((float) $equity->firstWhere('account_code', '3106')['amount'])->toBe(5_000_000.0)
        ->and((float) $equity->firstWhere('account_name', 'SHU Tahun Berjalan')['amount'])->toBe(1_000_000.0)
        ->and((float) $balanceSheet['assets']['total_assets'])->toBe(6_000_000.0)
        ->and($balanceSheet['is_balanced'])->toBeTrue();

    $equityStatement = $reports->getEquityStatement($this->cooperative->id, '2026-01-01', '2026-02-28');
    $currentYearShu = collect($equityStatement['equity_accounts'])->firstWhere('account_name', 'SHU Tahun Berjalan');

    expect((float) $currentYearShu['beginning_balance'])->toBe(0.0)
        ->and((float) $currentYearShu['ending_balance'])->toBe(1_000_000.0)
        ->and((float) $equityStatement['total_beginning_equity'])->toBe(5_000_000.0)
        ->and((float) $equityStatement['total_ending_equity'])->toBe(6_000_000.0);
});

it('menggabungkan SHU tahun berjalan ke kolom SHU di halaman perubahan ekuitas', function (): void {
    postedJournal($this->cooperative->id, '2025-06-01', [
        '1101' => [5_000_000, 0],
        '4205' => [0, 5_000_000],
    ]);

    $closing = app(JournalEntryService::class)->generateClosingEntries($this->cooperative->id, '2025-01-01', '2025-12-31');

    foreach ($closing['journals'] as $journal) {
        $journal->update(['status' => 'posted', 'posted_at' => now()]);
    }

    postedJournal($this->cooperative->id, '2026-02-01', [
        '1101' => [1_000_000, 0],
        '4205' => [0, 1_000_000],
    ]);

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $data = Livewire::test(EquityStatementReport::class)
        ->set('pageFilters', ['start_date' => '2026-01-01', 'end_date' => '2026-02-28'])
        ->instance()
        ->getEquityStatementData();

    $shu = collect($data['grouped_accounts']['shu'])->firstWhere('account_code', '3106');

    expect($data['grouped_accounts']['shu'])->toHaveCount(1)
        ->and((float) $shu['beginning_balance'])->toBe(5_000_000.0)
        ->and((float) $shu['ending_balance'])->toBe(6_000_000.0)
        ->and(collect($data['grouped_accounts']['other'])->pluck('account_name'))->not->toContain(FinancialReportService::CURRENT_YEAR_SHU_LABEL);
});

it('tetap seimbang ketika belum pernah ada jurnal penutup', function (): void {
    postedJournal($this->cooperative->id, '2025-06-01', [
        '1101' => [2_000_000, 0],
        '4205' => [0, 2_000_000],
    ]);
    postedJournal($this->cooperative->id, '2026-02-01', [
        '1101' => [500_000, 0],
        '4205' => [0, 500_000],
    ]);

    $balanceSheet = app(FinancialReportService::class)->getBalanceSheet($this->cooperative->id, '2026-02-28');
    $equity = collect($balanceSheet['equity']['equity_accounts']);

    expect((float) $equity->firstWhere('account_code', '3106')['amount'])->toBe(0.0)
        ->and((float) $equity->firstWhere('account_name', 'SHU Tahun Berjalan')['amount'])->toBe(2_500_000.0)
        ->and($balanceSheet['is_balanced'])->toBeTrue();
});
