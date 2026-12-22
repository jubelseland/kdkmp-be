<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\IncomeStatementReport;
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

    $this->cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-phu', 'name' => 'Kop PHU', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = fn (string $code, string $name, string $type, string $normal, string $category): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name, 'account_type' => $type,
        'normal_balance' => $normal, 'category' => $category, 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    $this->cash = $account('1101', 'Kas Uji', 'asset', 'debit', 'Aset Lancar');
    $this->sales = $account('4101', 'Penjualan Uji', 'revenue', 'credit', 'Pendapatan Operasional');
    $this->wages = $account('5204', 'Beban Gaji Uji', 'expense', 'debit', 'Beban Operasional');

    $year = now()->subYear()->year;
    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => "{$year}-12-31",
        'description' => 'Saldo awal uji', 'journal_type' => 'opening_balance', 'status' => 'draft',
    ]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->cash->id, 'debit_amount' => 90_000, 'credit_amount' => 0, 'order' => 1]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->wages->id, 'debit_amount' => 10_000, 'credit_amount' => 0, 'order' => 2]);
    JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $this->sales->id, 'debit_amount' => 0, 'credit_amount' => 100_000, 'order' => 3]);
    $journal->update(['status' => 'posted']);
    $this->lastYear = $year;

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

it('menunjuk tahun yang punya transaksi saat periode kosong', function (): void {
    Livewire::test(IncomeStatementReport::class)
        ->assertSee('Belum ada transaksi pada periode ini')
        ->assertSee("Lihat tahun {$this->lastYear}")
        ->call('setYear', $this->lastYear)
        ->assertDontSee('Belum ada transaksi pada periode ini')
        ->assertSee('Penjualan Uji')
        ->assertSee('Beban Gaji Uji');
});

it('tidak menampilkan kode mentah dan tidak error saat ada data', function (): void {
    Livewire::test(IncomeStatementReport::class)
        ->call('setPeriod', 'last_year')
        ->assertSuccessful()
        ->assertDontSee('$memberSummary')
        ->assertDontSee('member_summary')
        ->assertSee('SHU Setelah Pajak')
        ->assertDontSee('Total HPP');
});

it('mengikuti tanggal yang dipilih dan boleh memilih tanggal mendatang', function (): void {
    Livewire::test(IncomeStatementReport::class)
        ->set('startDate', now()->addMonth()->startOfMonth()->toDateString())
        ->set('endDate', now()->addMonths(2)->endOfMonth()->toDateString())
        ->assertSee('Belum ada transaksi pada periode ini');
});

it('membuka buku besar dari kode akun di laporan', function (): void {
    Livewire::test(IncomeStatementReport::class)
        ->call('setYear', $this->lastYear)
        ->assertSeeHtml("mountAction('ledger', { code: '4101' })")
        ->mountAction('ledger', ['code' => '4101'])
        ->assertMountedActionModalSee('Buku Besar - 4101');
});

it('mengekspor sesuai periode di halaman', function (): void {
    Livewire::test(IncomeStatementReport::class)
        ->call('setYear', $this->lastYear)
        ->callAction('export_excel')
        ->assertFileDownloaded();
});

it('menyebutkan daftar tahun bertransaksi', function (): void {
    $years = Livewire::test(IncomeStatementReport::class)->instance()->getYearsWithActivity();

    expect($years)->toBe([$this->lastYear]);
});
