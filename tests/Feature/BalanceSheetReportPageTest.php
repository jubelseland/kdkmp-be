<?php

use App\Enums\CooperativeType;
use App\Exports\BalanceSheetExport;
use App\Filament\Pages\BalanceSheetReport;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    Gate::before(fn (): bool => true);

    $this->cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-lp', 'name' => 'Kop LP', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = fn (string $code, string $name, string $type, string $normal, string $category): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name, 'account_type' => $type,
        'normal_balance' => $normal, 'category' => $category, 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    $this->cash = $account('1101', 'Kas Uji', 'asset', 'debit', 'Aset Lancar');
    $this->capital = $account('3101', 'Modal Uji', 'equity', 'credit', 'Ekuitas');
    $account('1199', 'Piutang Menganggur', 'asset', 'debit', 'Aset Lancar');

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => now()->subMonths(2)->toDateString(),
        'description' => 'Saldo awal uji', 'journal_type' => 'opening_balance', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->capital->id, 'debit_amount' => 0, 'credit_amount' => 1_000_000, 'order' => 2]);
    $journal->update(['status' => 'posted']);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

it('menampilkan laporan seimbang dengan akun bersaldo saja secara bawaan', function (): void {
    Livewire::test(BalanceSheetReport::class)
        ->assertSee('Kas Uji')
        ->assertSee('Modal Uji')
        ->assertDontSee('Piutang Menganggur')
        ->assertDontSee('Aset Tak Berwujud')
        ->assertSee('Seimbang')
        ->set('showZero', true)
        ->assertSee('Piutang Menganggur');
});

it('mengikuti tanggal yang dipilih dan boleh memilih tanggal mendatang', function (): void {
    Livewire::test(BalanceSheetReport::class)
        ->set('reportDate', now()->subYear()->toDateString())
        ->assertDontSee('Kas Uji')
        ->call('setReportDate', now()->addMonths(3)->toDateString())
        ->assertSee('Kas Uji');
});

it('membuka buku besar akun dari baris laporan', function (): void {
    Livewire::test(BalanceSheetReport::class)
        ->assertSeeHtml("mountAction('ledger', { code: '1101' })")
        ->mountAction('ledger', ['code' => '1101'])
        ->assertMountedActionModalSee('Buku Besar - 1101');
});

it('mengekspor sesuai tanggal di halaman', function (): void {
    Livewire::test(BalanceSheetReport::class)
        ->callAction('export_excel')
        ->assertFileDownloaded();
});

it('menampilkan nilai negatif apa adanya', function (): void {
    $page = new BalanceSheetReport;

    expect($page->formatAmount(-2500))->toBe('-2.500')
        ->and($page->formatAmount(0.001))->toBe('-')
        ->and($page->formatAmount(1500000))->toBe('1.500.000');
});

it('menampilkan kolom pembanding dengan selisih per akun', function (): void {
    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => now()->toDateString(),
        'description' => 'Setoran uji', 'journal_type' => 'general', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 250_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->capital->id, 'debit_amount' => 0, 'credit_amount' => 250_000, 'order' => 2]);
    $journal->update(['status' => 'posted']);

    $page = Livewire::test(BalanceSheetReport::class)
        ->assertDontSee('Selisih')
        ->set('compare', true)
        ->set('compareDate', now()->subMonth()->toDateString())
        ->assertSee('Selisih')
        ->assertSee('+250.000')
        ->assertSee('1.250.000')
        ->assertSee('1.000.000')
        ->instance();

    $sections = $page->buildSections(
        $page->getBalanceSheetData(),
        $page->getBalanceSheetData($page->getComparisonDate())
    );
    $cashRow = collect($sections[0]['groups'][0]['rows'])->firstWhere('code', '1101');

    expect($cashRow['amount'])->toBe(1_250_000.0)
        ->and($cashRow['compare'])->toBe(1_000_000.0)
        ->and($sections[0]['compare_total'])->toBe(1_000_000.0);
});

it('mengisi tanggal pembanding dengan tanggal yang sama tahun lalu', function (): void {
    Livewire::test(BalanceSheetReport::class)
        ->set('reportDate', '2026-12-31')
        ->assertSet('compareDate', '2025-12-31');
});

it('mengekspor dengan kolom pembanding', function (): void {
    $export = new BalanceSheetExport($this->cooperative->id, now()->toDateString(), now()->subMonths(3)->toDateString());

    expect($export->headings())->toHaveCount(4)
        ->and($export->headings()[3])->toBe('Selisih');

    $cash = $export->collection()->first(fn (array $row): bool => str_starts_with($row['description'], '1101'));

    expect($cash['amount'])->toBe(1_000_000.0)->and($cash['compare'])->toBe(0.0);
    expect($export->map($cash))->toBe([$cash['description'], 1_000_000.0, 0.0, 1_000_000.0]);

    Livewire::test(BalanceSheetReport::class)
        ->set('compare', true)
        ->callAction('export_excel')
        ->assertFileDownloaded();
});
