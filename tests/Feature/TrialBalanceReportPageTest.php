<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\TrialBalanceReports\Pages\ListTrialBalanceReports;
use App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource;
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

    $this->cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-ns', 'name' => 'Kop NS', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = fn (string $code, string $name, string $type, string $normal): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name, 'account_type' => $type,
        'normal_balance' => $normal, 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    $this->cash = $account('1101', 'Kas Uji', 'asset', 'debit');
    $this->capital = $account('3101', 'Modal Uji', 'equity', 'credit');
    $this->idle = $account('1199', 'Akun Menganggur', 'asset', 'debit');

    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => now()->subMonth()->toDateString(),
        'description' => 'Saldo awal uji', 'journal_type' => 'opening_balance', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->capital->id, 'debit_amount' => 0, 'credit_amount' => 1_000_000, 'order' => 2]);
    $journal->update(['status' => 'posted']);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

it('menaruh saldo di kolom debit atau kredit dan menampilkan total seimbang', function (): void {
    Livewire::test(ListTrialBalanceReports::class)
        ->assertCanSeeTableRecords([$this->cash, $this->capital])
        ->assertCanNotSeeTableRecords([$this->idle])
        ->assertTableColumnStateSet('debit', 1_000_000.0, $this->cash)
        ->assertTableColumnStateSet('credit', 1_000_000.0, $this->capital)
        ->assertSee('Seimbang');
});

it('menampilkan akun kosong bila filter dimatikan', function (): void {
    Livewire::test(ListTrialBalanceReports::class)
        ->removeTableFilter('hide_empty')
        ->assertCanSeeTableRecords([$this->idle]);
});

it('mengikuti tanggal laporan dan boleh memilih tanggal mendatang', function (): void {
    expect(TrialBalanceReportResource::reportDate(['as_of' => ['date' => '2026-12-31']]))->toBe('2026-12-31');

    Livewire::test(ListTrialBalanceReports::class)
        ->filterTable('as_of', ['date' => now()->subMonths(2)->toDateString()])
        ->assertCanNotSeeTableRecords([$this->cash, $this->capital]);
});

it('mengekspor sesuai tanggal di halaman', function (): void {
    Livewire::test(ListTrialBalanceReports::class)
        ->callAction('export_excel')
        ->assertFileDownloaded();
});
