<?php

use App\Enums\CooperativeType;
use App\Exports\CashFlowExport;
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

function arusKasFixture(): array
{
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $cooperative = Cooperative::create(['name' => 'Koperasi Arus Kas', 'slug' => 'arus-'.uniqid(), 'status' => 'active', 'type' => CooperativeType::KDKMP]);
    $account = fn (string $code, string $flow, string $type, string $balance): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $cooperative->id, 'code' => $code, 'name' => "Akun {$code}", 'account_type' => $type,
        'category' => 'Aset Lancar', 'normal_balance' => $balance, 'cash_flow_category' => $flow, 'is_active' => true,
    ]);

    return [
        'cooperative' => $cooperative,
        'cash' => $account('1101', 'cash_equivalent', 'asset', 'debit'),
        'operating' => $account('4101', 'operating', 'revenue', 'credit'),
        'financing' => $account('3101', 'financing', 'equity', 'credit'),
    ];
}

function arusKasJurnal(array $fixture, string $other, string $date, int $amount, string $type = 'general'): void
{
    $entry = JournalEntry::create([
        'cooperative_id' => $fixture['cooperative']->id, 'journal_number' => 'JV-'.uniqid(), 'journal_date' => $date,
        'description' => 'Uji', 'journal_type' => $type, 'status' => 'posted',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $fixture['cash']->id, 'debit_amount' => $amount, 'credit_amount' => 0, 'order' => 0]);
    JournalEntryDetail::create(['journal_entry_id' => $entry->id, 'chart_of_account_id' => $fixture[$other]->id, 'debit_amount' => 0, 'credit_amount' => $amount, 'order' => 1]);
}

beforeEach(function (): void {
    $this->fixture = arusKasFixture();
    $this->cooperative = $this->fixture['cooperative'];

    arusKasJurnal($this->fixture, 'operating', '2026-01-01', 47_000, 'opening_balance');
    arusKasJurnal($this->fixture, 'operating', '2026-02-01', 500);
    arusKasJurnal($this->fixture, 'financing', '2026-02-02', 300);

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
});

it('memisahkan kas saldo awal migrasi dari arus kas operasi', function (): void {
    $statement = app(FinancialReportService::class)->getCashFlowStatement($this->cooperative->id, '2026-01-01', '2026-12-31');

    expect($statement['opening_balance_cash'])->toBe(47_000.0)
        ->and($statement['operating_activities']['total'])->toBe(500.0)
        ->and($statement['financing_activities']['total'])->toBe(300.0)
        ->and($statement['ending_cash_balance'])->toBe(47_800.0)
        ->and($statement['is_balanced'])->toBeTrue();

    $summary = app(FinancialReportService::class)->getCashFlowSummary($this->cooperative->id, '2026-01-01', '2026-12-31');

    expect($summary['ending_cash_balance'])->toBe(47_800.0)->and($summary['is_balanced'])->toBeTrue();
});

it('merinci arus kas per akun lawan dan menjadikan saldo awal bagian saldo awal periode berikutnya', function (): void {
    $statement = app(FinancialReportService::class)->getCashFlowStatement($this->cooperative->id, '2026-02-01', '2026-12-31');

    expect($statement['beginning_cash_balance'])->toBe(47_000.0)
        ->and($statement['opening_balance_cash'])->toBe(0.0)
        ->and($statement['operating_activities']['items'][0]['account_code'])->toBe('4101')
        ->and($statement['operating_activities']['items'][0]['account_name'])->toBe('Akun 4101')
        ->and($statement['is_balanced'])->toBeTrue();
});

it('menampilkan laporan arus kas lengkap dengan tautan Buku Besar', function (): void {
    Livewire::test(ListCashFlowReports::class)
        ->set('filterStartDate', '2026-01-01')
        ->set('filterEndDate', '2026-12-31')
        ->assertSee('Arus kas dari aktivitas operasi')
        ->assertSee('Arus kas bersih dari aktivitas pendanaan')
        ->assertSee('Saldo kas dari saldo awal migrasi')
        ->assertSee('Sesuai saldo kas dan bank')
        ->assertSee('47.800')
        ->assertSeeHtml("mountAction('ledger', { code: '4101' })");
});

it('mengganti periode dengan tombol cepat', function (): void {
    Livewire::test(ListCashFlowReports::class)
        ->call('setPeriod', 'last_year')
        ->assertSet('filterStartDate', now()->subYear()->startOfYear()->format('Y-m-d'))
        ->assertSet('filterEndDate', now()->subYear()->endOfYear()->format('Y-m-d'));
});

it('mengekspor saldo awal migrasi dan mengikuti periode halaman', function (): void {
    $rows = (new CashFlowExport($this->cooperative->id, '2026-01-01', '2026-12-31'))->collection();

    expect($rows->firstWhere('description', 'SALDO KAS DARI SALDO AWAL MIGRASI')['amount'])->toBe(47_000.0);

    Livewire::test(ListCashFlowReports::class)
        ->set('filterStartDate', '2026-01-01')
        ->set('filterEndDate', '2026-12-31')
        ->callAction('export_excel')
        ->assertFileDownloaded();
});
