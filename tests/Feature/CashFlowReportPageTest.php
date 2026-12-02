<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\CashFlowReports\Pages\ListCashFlowReports;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\User;
use App\Services\FinancialReportService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{cooperative: Cooperative, cash: ChartOfAccount, operating: ChartOfAccount, investing: ChartOfAccount, financing: ChartOfAccount}
 */
function cashFlowPageFixture(): array
{
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Arus Kas',
        'slug' => 'arus-kas-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $account = fn (string $code, string $flow, string $type, string $balance): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => $code,
        'name' => "Akun {$code}",
        'account_type' => $type,
        'category' => 'Aset Lancar',
        'normal_balance' => $balance,
        'cash_flow_category' => $flow,
        'is_active' => true,
    ]);

    return [
        'cooperative' => $cooperative,
        'cash' => $account('1101', 'cash_equivalent', 'asset', 'debit'),
        'operating' => $account('4101', 'operating', 'revenue', 'credit'),
        'investing' => $account('1501', 'investing', 'asset', 'debit'),
        'financing' => $account('3101', 'financing', 'equity', 'credit'),
    ];
}

function postCashFlowEntry(Cooperative $cooperative, ChartOfAccount $cash, ChartOfAccount $other, string $date, int $amount, string $description): JournalEntry
{
    $entry = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_number' => 'JV-'.uniqid(),
        'journal_date' => $date,
        'description' => $description,
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $cash->id, 'debit_amount' => $amount, 'credit_amount' => 0, 'order' => 0]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $other->id, 'debit_amount' => 0, 'credit_amount' => $amount, 'order' => 1]);

    return $entry;
}

it('ringkasan arus kas sama dengan laporan lengkapnya', function () {
    ['cooperative' => $cooperative, 'cash' => $cash, 'operating' => $operating, 'investing' => $investing, 'financing' => $financing] = cashFlowPageFixture();

    postCashFlowEntry($cooperative, $cash, $operating, '2026-02-01', 500_000, 'Penjualan');
    postCashFlowEntry($cooperative, $cash, $investing, '2026-02-02', 200_000, 'Aset');
    postCashFlowEntry($cooperative, $cash, $financing, '2026-02-03', 300_000, 'Modal');
    postCashFlowEntry($cooperative, $cash, $operating, '2025-12-15', 100_000, 'Sebelum periode');

    $service = app(FinancialReportService::class);
    $summary = $service->getCashFlowSummary($cooperative->id, '2026-01-01', '2026-12-31');
    $full = $service->getCashFlowStatement($cooperative->id, '2026-01-01', '2026-12-31');

    expect($summary['beginning_cash_balance'])->toBe($full['beginning_cash_balance'])
        ->and($summary['operating_total'])->toBe((float) $full['operating_activities']['total'])
        ->and($summary['net_cash_flow'])->toBe((float) $full['net_cash_flow'])
        ->and($summary['ending_cash_balance'])->toBe((float) $full['ending_cash_balance'])
        ->and($summary['is_balanced'])->toBe($full['is_balanced'])
        ->and($summary['operating_total'])->toBe(500_000.0)
        ->and($summary['beginning_cash_balance'])->toBe(100_000.0);
});

it('memilih satu akun lawan terbesar per jurnal tanpa menggandakan mutasi kas', function () {
    ['cooperative' => $cooperative, 'cash' => $cash, 'operating' => $operating, 'investing' => $investing] = cashFlowPageFixture();

    $entry = JournalEntry::create([
        'cooperative_id' => $cooperative->id, 'journal_number' => 'JV-SPLIT', 'journal_date' => '2026-03-01',
        'description' => 'Jurnal dengan dua lawan', 'journal_type' => 'general', 'status' => 'posted',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0, 'order' => 0]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $operating->id, 'debit_amount' => 0, 'credit_amount' => 700_000, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $investing->id, 'debit_amount' => 0, 'credit_amount' => 300_000, 'order' => 2]);

    $rows = app(FinancialReportService::class)
        ->queryCashFlowJournalDetailLines($cooperative->id, '2026-01-01', '2026-12-31')
        ->select(['jed.id', 'other_detail_coa.cash_flow_category as category'])
        ->get();

    // Satu baris kas, dengan lawan terbesar (operasi 700 ribu), bukan dua baris.
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->category)->toBe('operating');
});

it('memaginasi tabel laporan dan mengurutkan kategori Operasi, Investasi, Pendanaan', function () {
    ['cooperative' => $cooperative, 'cash' => $cash, 'operating' => $operating, 'investing' => $investing, 'financing' => $financing] = cashFlowPageFixture();

    foreach (range(1, 60) as $i) {
        postCashFlowEntry($cooperative, $cash, [$financing, $investing, $operating][$i % 3], now()->startOfYear()->addDays($i)->toDateString(), 1_000 * $i, "Transaksi {$i}");
    }

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    $table = Livewire::test(ListCashFlowReports::class)->instance()->getTable();
    $page = Livewire::test(ListCashFlowReports::class)->instance()->getTableRecords();

    expect($table->isPaginated())->toBeTrue()
        ->and($page->count())->toBeLessThanOrEqual(50)
        ->and($page->total())->toBe(60)
        ->and($page->pluck('category')->unique()->values()->all())->toBe(['Operasi', 'Investasi', 'Pendanaan']);
});
