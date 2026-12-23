<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource;
use App\Filament\Resources\GeneralLedgerReports\Pages\ListGeneralLedgerReports;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Livewire\GeneralLedgerDetailModal;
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

    $this->cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-bb', 'name' => 'Kop BB', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = fn (string $code, string $name, string $type, string $normal): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name, 'account_type' => $type,
        'normal_balance' => $normal, 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    $this->cash = $account('1101', 'Kas Uji', 'asset', 'debit');
    $this->capital = $account('3101', 'Modal Uji', 'equity', 'credit');
    $this->idle = $account('1199', 'Akun Menganggur', 'asset', 'debit');

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => now()->startOfMonth()->subMonth()->toDateString(),
        'description' => 'Saldo awal uji', 'journal_type' => 'opening_balance', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->capital->id, 'debit_amount' => 0, 'credit_amount' => 1_000_000, 'order' => 2]);
    $journal->update(['status' => 'posted']);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

it('menampilkan saldo awal, mutasi, dan saldo akhir dengan sisi debit atau kredit', function (): void {
    Livewire::test(ListGeneralLedgerReports::class)
        ->assertTableColumnExists('opening')
        ->assertCanSeeTableRecords([$this->cash, $this->capital])
        ->assertTableColumnStateSet('opening', 'Rp 1.000.000 D', $this->cash)
        ->assertTableColumnStateSet('opening', 'Rp 1.000.000 K', $this->capital)
        ->assertTableColumnStateSet('closing', 'Rp 1.000.000 K', $this->capital)
        ->assertSee('Seimbang');
});

it('menyembunyikan akun tanpa transaksi secara bawaan', function (): void {
    Livewire::test(ListGeneralLedgerReports::class)
        ->assertCanNotSeeTableRecords([$this->idle])
        ->removeTableFilter('hide_empty')
        ->assertCanSeeTableRecords([$this->idle]);
});

it('mengekspor sesuai periode yang dipilih di halaman', function (): void {
    $period = GeneralLedgerReportResource::periodFromFilters(['date_range' => ['start_date' => '2026-03-01', 'end_date' => '2026-03-31']]);

    expect($period)->toBe(['start' => '2026-03-01', 'end' => '2026-03-31']);

    Livewire::test(ListGeneralLedgerReports::class)
        ->callAction('export_excel')
        ->assertFileDownloaded();
});

it('menuliskan sisi pada nilai bersih', function (): void {
    expect(GeneralLedgerReportResource::balanceText(0, 0))->toBe('-')
        ->and(GeneralLedgerReportResource::balanceText(5000, 1000))->toBe('Rp 4.000 D')
        ->and(GeneralLedgerReportResource::balanceText(0, 2500))->toBe('Rp 2.500 K');
});

it('menampilkan riwayat akun dengan nomor jurnal yang bisa diklik dan total', function (): void {
    $journal = JournalEntry::query()->where('journal_type', 'opening_balance')->sole();
    $start = now()->startOfMonth()->toDateString();
    $second = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => $start, 'description' => 'Setoran uji',
        'journal_type' => 'general', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $second->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 250_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $second->id, 'chart_of_account_id' => $this->capital->id, 'debit_amount' => 0, 'credit_amount' => 250_000, 'order' => 2]);
    $second->update(['status' => 'posted']);

    Livewire::test(GeneralLedgerDetailModal::class, ['accountCode' => '1101', 'startDate' => $start, 'endDate' => now()->toDateString()])
        ->assertSeeHtml(JournalEntryResource::getUrl('view', ['record' => $second->id]))
        ->assertSee($second->fresh()->journal_number)
        ->assertSee('Saldo awal')
        ->assertSee('Rp 1.000.000 D')
        ->assertSee('Rp 250.000')
        ->assertSee('Rp 1.250.000 D')
        ->assertDontSeeHtml(JournalEntryResource::getUrl('view', ['record' => $journal->id]));
});

it('menguraikan saldo awal menjadi jurnal-jurnalnya lalu kembali ke periode semula', function (): void {
    $opening = JournalEntry::query()->where('journal_type', 'opening_balance')->sole();
    $start = now()->startOfMonth()->toDateString();

    Livewire::test(GeneralLedgerDetailModal::class, ['accountCode' => '1101', 'startDate' => $start, 'endDate' => now()->toDateString()])
        ->assertSee('Lihat rinciannya')
        ->assertDontSeeHtml(JournalEntryResource::getUrl('view', ['record' => $opening->id]))
        ->call('showFromBeginning')
        ->assertSeeHtml(JournalEntryResource::getUrl('view', ['record' => $opening->id]))
        ->assertSee('Kembali ke periode semula')
        ->call('backToSelectedPeriod')
        ->assertSee('Lihat rinciannya');
});

it('menulis saldo nol tanpa sisi debit atau kredit di riwayat akun', function (): void {
    Livewire::test(GeneralLedgerDetailModal::class, ['accountCode' => '1199', 'startDate' => now()->startOfMonth()->toDateString(), 'endDate' => now()->toDateString()])
        ->assertSee('Rp 0')
        ->assertDontSee('Rp 0 D')
        ->assertDontSee('Rp 0 K');
});
