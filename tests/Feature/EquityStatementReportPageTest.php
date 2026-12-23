<?php

use App\Enums\CooperativeType;
use App\Exports\EquityStatementExport;
use App\Filament\Pages\EquityStatementReport;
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

    $this->cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-eq', 'name' => 'Kop EQ', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = fn (string $code, string $name, string $type, string $normal, string $category): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id, 'code' => $code, 'name' => $name, 'account_type' => $type,
        'normal_balance' => $normal, 'category' => $category, 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    $cash = $account('1101', 'Kas Uji', 'asset', 'debit', 'Aset Lancar');
    $pokok = $account('3101', 'Simpanan Pokok', 'equity', 'credit', 'Ekuitas');
    $cadangan = $account('3104', 'Cadangan Umum', 'equity', 'credit', 'Ekuitas');
    $sales = $account('4101', 'Penjualan Uji', 'revenue', 'credit', 'Pendapatan Operasional');
    $wages = $account('5204', 'Beban Gaji Uji', 'expense', 'debit', 'Beban Operasional');
    $tax = $account('5210', 'Beban Pajak', 'expense', 'debit', 'Beban Operasional');

    $this->lastYear = now()->subYear()->year;
    $journal = JournalEntry::create([
        'cooperative_id' => $this->cooperative->id, 'journal_date' => "{$this->lastYear}-12-31",
        'description' => 'Saldo awal uji', 'journal_type' => 'opening_balance', 'status' => 'draft',
    ]);
    foreach ([[$cash, 100_000, 0], [$wages, 10_000, 0], [$tax, 2_000, 0], [$pokok, 0, 20_000], [$cadangan, 0, 30_000], [$sales, 0, 62_000]] as $order => [$coa, $debit, $credit]) {
        JournalEntryDetail::create(['journal_entry_id' => $journal->id, 'chart_of_account_id' => $coa->id, 'debit_amount' => $debit, 'credit_amount' => $credit, 'order' => $order + 1]);
    }
    $journal->update(['status' => 'posted']);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

function equityRows(array $data): array
{
    return collect($data['matrix']['rows'])->keyBy('label')->all();
}

it('memakai SHU setelah pajak dan memuat saldo cadangan dari saldo awal', function (): void {
    $page = Livewire::test(EquityStatementReport::class)
        ->set('startDate', "{$this->lastYear}-01-01")
        ->set('endDate', "{$this->lastYear}-12-31")
        ->instance();

    $data = $page->getEquityStatementData();
    $rows = equityRows($data);
    $ending = collect($data['matrix']['rows'])->firstWhere('type', 'ending');

    expect($ending['cells']['shu'])->toBe(50_000.0)
        ->and($ending['cells']['cadangan'])->toBe(30_000.0)
        ->and($ending['cells']['simpanan_pokok'])->toBe(20_000.0)
        ->and($ending['total'])->toBe(100_000.0)
        ->and($ending['total'])->toBe((float) $data['total_ending_equity'])
        ->and($rows['Sisa hasil usaha sebelum pajak']['cells']['shu'])->toBe(52_000.0)
        ->and($rows['Pajak penghasilan']['cells']['shu'])->toBe(-2_000.0)
        ->and($rows['Mutasi lainnya (jurnal langsung, saldo awal migrasi)']['cells']['cadangan'])->toBe(30_000.0);
});

it('menampilkan tabel dan menyembunyikan baris tanpa mutasi', function (): void {
    Livewire::test(EquityStatementReport::class)
        ->call('setPeriod', 'last_year')
        ->assertSee('Pajak penghasilan')
        ->assertSee('Mutasi lainnya')
        ->assertSee('Total Ekuitas')
        ->assertDontSee('Penerimaan hibah')
        ->assertDontSee('Pengurangan simpanan wajib')
        ->assertSee('31 Desember '.$this->lastYear);
});

it('menampilkan pesan bila periode tidak punya saldo', function (): void {
    Livewire::test(EquityStatementReport::class)
        ->set('startDate', '2001-01-01')
        ->set('endDate', '2001-12-31')
        ->assertSee('Belum ada saldo atau perubahan ekuitas pada periode ini');
});

it('menulis nilai negatif dalam kurung', function (): void {
    $page = new EquityStatementReport;

    expect($page->formatAmount(-1500))->toBe('(1.500)')
        ->and($page->formatAmount(0))->toBe('-')
        ->and($page->formatAmount(2500000))->toBe('2.500.000');
});

it('mengekspor dengan kolom total dan sesuai periode di halaman', function (): void {
    $export = new EquityStatementExport($this->cooperative->id, "{$this->lastYear}-01-01", "{$this->lastYear}-12-31");

    expect($export->headings())->toHaveCount(8)
        ->and($export->headings()[7])->toBe('Total Ekuitas');

    $ending = $export->collection()->firstWhere('type', 'ending');

    expect($ending['total'])->toBe(100_000.0);

    Livewire::test(EquityStatementReport::class)
        ->call('setPeriod', 'last_year')
        ->callAction('export_excel')
        ->assertFileDownloaded();
});
