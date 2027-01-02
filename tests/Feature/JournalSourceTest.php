<?php

declare(strict_types=1);

use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Filament\Resources\JournalEntries\Pages\ViewJournalEntry;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Support\JournalSource;
use App\Models\ConsignmentSettlement;
use App\Models\JournalEntry;
use App\Models\PosTransaction;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Services\JournalEntryService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $product = $this->world->product();
    $this->world->receive($product, 10);
    $this->sale = $this->world->sell([[$product, 4]]);
    app(ConsignmentCountService::class)->record($this->world->siti, 'payout', [['product_id' => $product->id, 'expected' => 6, 'shelf' => 6]], $this->world->manager);
    $this->settlement = app(ConsignmentSettlementService::class)->pay($this->world->siti, 'cash', 40000, $this->world->treasurer);
    $this->journalOf = fn ($document): JournalEntry => JournalEntry::query()->where('reference_type', $document::class)->where('reference_id', $document->id)->firstOrFail();
    $this->world->grant($this->world->treasurer, 'ViewAny:JournalEntry', 'View:JournalEntry', 'ViewAny:PosTransaction', 'View:PosTransaction');
    $this->actingAs($this->world->treasurer);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->world->cooperative->refresh(), isQuiet: true);
});

it('menautkan jurnal otomatis ke dokumen asalnya di daftar dan rincian', function () {
    $sale = ($this->journalOf)($this->sale);
    $payment = ($this->journalOf)($this->settlement);
    $saleUrl = PosTransactionResource::getUrl('view', ['record' => $this->sale]);
    $paymentUrl = ConsignmentSettlementResource::getUrl('index', ['search' => $this->settlement->settlement_number]);

    Livewire::test(ListJournalEntries::class)
        ->assertTableColumnStateSet('source', $this->sale->transaction_number, $sale)
        ->assertTableColumnStateSet('source', $this->settlement->settlement_number, $payment)
        ->assertSee([$saleUrl, $paymentUrl, 'Penjualan kasir', 'Pembayaran penitip']);

    Livewire::test(ViewJournalEntry::class, ['record' => $sale->getRouteKey()])
        ->assertSee([$saleUrl, 'Penjualan kasir · '.$this->sale->transaction_number]);
});

it('menampilkan nomor tanpa tautan bila pengguna tidak boleh membuka dokumennya', function () {
    $this->actingAs($this->world->clerk);
    $sale = ($this->journalOf)($this->sale);

    expect(JournalSource::number($sale))->toBe($this->sale->transaction_number)
        ->and(JournalSource::url($sale))->toBeNull();
});

it('membedakan jurnal manual, pembalik, dan dokumen yang sudah tidak ada', function () {
    $sale = ($this->journalOf)($this->sale);
    $manual = new JournalEntry(['cooperative_id' => $this->world->cooperative->id, 'journal_type' => 'general']);
    $missing = new JournalEntry(['cooperative_id' => $this->world->cooperative->id, 'reference_type' => PosTransaction::class, 'reference_id' => 999999]);
    $sale->update(['status' => 'posted']);
    $reversal = app(JournalEntryService::class)->reverse($sale->fresh());

    expect(JournalSource::label($manual))->toBeNull()
        ->and(JournalSource::number($manual))->toBeNull()
        ->and(JournalSource::number($missing))->toBe('#999999 (sudah dihapus)')
        ->and(JournalSource::url($missing))->toBeNull()
        ->and(JournalSource::label($reversal))->toBe('Jurnal asal')
        ->and(JournalSource::number($reversal))->toBe($sale->journal_number)
        ->and(JournalSource::url($reversal))->toContain((string) $sale->id);
});

it('tidak membocorkan dokumen milik koperasi lain', function () {
    $foreign = new JournalEntry(['cooperative_id' => $this->world->cooperative->id + 1, 'reference_type' => ConsignmentSettlement::class, 'reference_id' => $this->settlement->id]);

    expect(JournalSource::url($foreign))->toBeNull()
        ->and(JournalSource::number($foreign))->not->toContain($this->settlement->settlement_number);
});

it('membaca dokumen satu halaman sekaligus per jenis', function () {
    $journals = collect(range(1, 5))->map(fn (): JournalEntry => new JournalEntry([
        'cooperative_id' => $this->world->cooperative->id, 'reference_type' => PosTransaction::class, 'reference_id' => $this->sale->id,
    ]));
    DB::enableQueryLog();
    $journals->each(fn (JournalEntry $journal) => JournalSource::number($journal, $journals));

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('mengurutkan jurnal menurut total debit dan total kredit', function (string $column) {
    // Penjualan 4 x Rp12.000 lebih besar daripada pembayaran penitip Rp40.000.
    $sale = ($this->journalOf)($this->sale);
    $payment = ($this->journalOf)($this->settlement);

    Livewire::test(ListJournalEntries::class)
        ->sortTable($column)
        ->assertCanSeeTableRecords([$payment, $sale], inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords([$sale, $payment], inOrder: true);
})->with(['total_debit', 'total_credit']);
