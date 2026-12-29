<?php

use App\Filament\Resources\PosTransactions\Pages\ListPosTransactions;
use App\Models\ChartOfAccount;
use App\Models\ConsignmentEntry;
use App\Models\JournalEntry;
use App\Models\JournalFailure;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\ProductStockLayer;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\JournalFailureService;
use App\Services\MemberCreditService;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use Filament\Actions\RestoreBulkAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

/** Kriteria terima konsinyasi: penjualan di kasir, diskon, dan retur pembeli. */
beforeEach(function () {
    $this->world = ConsignmentWorld::create();
});

function consignmentRights(): float
{
    return round((float) ConsignmentEntry::query()->unpaid()->sum('amount'), 2);
}

it('menjual satu bungkus tunai: kas Rp12.000, pendapatan Rp2.000, hak penitip Rp10.000', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 30);

    $sale = $this->world->sell([[$chips, 1]]);
    $detail = $sale->details()->sole();
    $entry = ConsignmentEntry::sole();

    expect($this->world->journal($sale))->toEqual(['1101' => 12000.0, '2107' => -10000.0, '4110' => -2000.0])
        ->and($chips->refresh()->stock_quantity)->toBe(29)
        ->and($this->world->layerTotal($chips))->toBe(29)
        ->and((float) $detail->cost_price)->toBe(10000.0)
        ->and((float) $detail->profit)->toBe(2000.0)
        ->and($entry->only(['kind', 'quantity', 'supplier_id', 'count_id', 'settlement_id']))->toBe([
            'kind' => 'sale', 'quantity' => 1, 'supplier_id' => $this->world->siti->id, 'count_id' => null, 'settlement_id' => null,
        ])
        ->and((float) $entry->amount)->toBe(10000.0)
        ->and((float) $entry->cooperative_share)->toBe(2000.0);
});

it('membukukan struk campuran per barang dan tetap seimbang', function () {
    $rice = $this->world->ownProduct();
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = $this->world->sell([[$rice, 1], [$chips, 2]]);

    expect($this->world->journal($sale))->toEqual([
        '1101' => 74000.0,
        '1111' => -40000.0,
        '2107' => -20000.0,
        '4102' => -50000.0,
        '4110' => -4000.0,
        '5101' => 40000.0,
    ])->and($rice->refresh()->stock_quantity)->toBe(49);
});

it('menghitung hak dari komisi atas harga normal, bukan dari harga anggota atau harga bertingkat', function () {
    $chips = $this->world->product(prices: [
        'scheme' => 'percent', 'value' => 10, 'member_selling_price' => 11500,
        'tiers' => [['min_quantity' => 5, 'price' => 11000]],
    ]);
    $this->world->receive($chips, 30);

    $this->world->sell([[$chips, 1]], buyer: $this->world->member('Budi'));
    $member = ConsignmentEntry::latest('id')->first();
    $this->world->sell([[$chips, 5]]);
    $tier = ConsignmentEntry::latest('id')->first();

    expect((float) $member->gross_amount)->toBe(11500.0)
        ->and((float) $member->amount)->toBe(10800.0)
        ->and((float) $member->cooperative_share)->toBe(700.0)
        ->and((float) $tier->gross_amount)->toBe(55000.0)
        ->and((float) $tier->amount)->toBe(54000.0);
});

it('mengunci hak saat terjual walau harga dasarnya berubah sesudahnya', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $this->world->sell([[$chips, 1]]);

    $service = app(ConsignmentProductService::class);
    $service->changePrices($chips->refresh(), [...$service->currentPrices($chips), 'value' => 11000], $this->world->manager);
    $this->world->sell([[$chips, 1]]);

    expect(ConsignmentEntry::orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all())->toBe([10000.0, 11000.0]);
});

it('memotong diskon dari bagian koperasi', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = $this->world->sell([[$chips, 1]], discount: '500');

    expect($this->world->journal($sale))->toEqual(['1101' => 11500.0, '2107' => -10000.0, '4110' => -1500.0]);
});

it('menolak diskon yang mengurangi hak penitip', function (array $line, string $discount) {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $this->world->checkout([[$chips, 1, ...$line]], $discount)
        ->assertSet('showConfirmationModal', false)
        ->assertNotified();

    expect(PosTransaction::count())->toBe(0)
        ->and($chips->refresh()->stock_quantity)->toBe(10);
})->with([
    'diskon transaksi Rp2.500' => [[], '2.500'],
    'diskon barang Rp2.500' => [[2500], ''],
]);

it('membebankan diskon struk campuran ke barang koperasi lebih dulu', function () {
    $rice = $this->world->ownProduct();
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = $this->world->sell([[$rice, 1], [$chips, 1]], discount: '5.000');
    expect($this->world->journal($sale))->toMatchArray(['1101' => 57000.0, '2107' => -10000.0, '4102' => -45000.0, '4110' => -2000.0]);

    $deep = $this->world->sell([[$rice, 1], [$chips, 1]], discount: '51.500');
    expect($this->world->journal($deep))->toMatchArray(['1101' => 10500.0, '2107' => -10000.0, '4110' => -500.0])
        ->and($this->world->journal($deep))->not->toHaveKey('4102');

    $this->world->checkout([[$rice, 1], [$chips, 1]], '52.500')->assertSet('showConfirmationModal', false);
});

it('mencatat hak yang sama untuk belanja kredit anggota', function () {
    $credit = $this->world->paymentMethod('Kredit anggota', PaymentMethod::TYPE_MEMBER_CREDIT);
    $buyer = $this->world->member('Budi');
    $service = app(MemberCreditService::class);
    $service->setLimit($buyer, 500_000, $this->world->manager, 'Limit awal');
    $this->world->grant($this->world->manager, MemberCreditService::PERMISSION_SELL);
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = $this->world->sell([[$chips, 2]], method: $credit, buyer: $buyer);

    expect($this->world->journal($sale))->toEqual(['1103' => 24000.0, '2107' => -20000.0, '4110' => -4000.0]);
});

it('mengambil setoran yang paling dekat kedaluwarsanya dan mencatat haknya per setoran', function () {
    $chips = $this->world->product();
    $late = $this->world->receive($chips, 5, '+20 days')->items->sole();
    $soon = $this->world->receive($chips, 3, '+5 days')->items->sole();

    $this->world->sell([[$chips, 4]]);

    expect(ConsignmentEntry::orderBy('id')->get(['consignment_receipt_item_id', 'quantity', 'amount'])->map(fn ($e) => [$e->consignment_receipt_item_id, $e->quantity, (float) $e->amount])->all())
        ->toBe([[$soon->id, 3, 30000.0], [$late->id, 1, 10000.0]]);
});

it('tidak menjual barang yang semua sisanya lewat tanggal, tetapi tetap menjual setoran yang masih baik', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5, '+2 days');
    $this->travel(3)->days();

    $this->world->checkout([[$chips, 1]])->assertSet('order_items', [])->assertNotified('Tidak bisa dijual');
    expect(PosTransaction::count())->toBe(0);

    $this->world->receive($chips, 4, '+10 days');
    // Diminta 6: hanya 4 yang belum lewat tanggal, jadi keranjang berhenti di 4.
    $this->world->sell([[$chips, 6]]);
    expect((int) PosTransactionDetail::sum('quantity'))->toBe(4)
        ->and($chips->refresh()->stock_quantity)->toBe(5);
});

it('mengembalikan stok ke setoran asal dan membatalkan hak saat pembeli meretur', function () {
    $rice = $this->world->ownProduct();
    $chips = $this->world->product();
    $item = $this->world->receive($chips, 10)->items->sole();
    $sale = $this->world->sell([[$rice, 1], [$chips, 2]]);

    app(PosRefundService::class)->refund($sale, $this->world->manager, 'Salah beli');

    expect($chips->refresh()->stock_quantity)->toBe(10)
        ->and(ProductStockLayer::where('consignment_receipt_item_id', $item->id)->sole()->quantity_remaining)->toBe(10)
        ->and($rice->refresh()->stock_quantity)->toBe(50)
        ->and(consignmentRights())->toBe(0.0)
        ->and($this->world->journal($sale))->toBe([])
        ->and($this->world->consignmentDebt())->toBe(0.0);
});

it('membatalkan hak saat transaksi dihapus dan mencatatnya lagi saat dipulihkan', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $sale = $this->world->sell([[$chips, 3]], discount: '1.000');

    $sale->delete();
    expect(consignmentRights())->toBe(0.0)->and($chips->refresh()->stock_quantity)->toBe(10);

    $sale->restore();
    expect(consignmentRights())->toBe(30000.0)
        ->and($chips->refresh()->stock_quantity)->toBe(7)
        ->and($this->world->layerTotal($chips))->toBe(7)
        ->and($this->world->consignmentDebt())->toBe(30000.0);

    $sale->refresh()->delete();
    expect(consignmentRights())->toBe(0.0)
        ->and(fn () => $sale->forceDelete())->toThrow(RuntimeException::class, 'tidak bisa dihapus permanen');
});

it('menolak retur barang yang sudah kedaluwarsa dan dibeli dua hari lalu', function (int $days, bool $allowed) {
    $cake = $this->world->product('Bolu Kukus', ['category' => 'wet_food']);
    $this->world->receive($cake, 5, 'today');
    $sale = $this->world->sell([[$cake, 1]]);
    $this->travel($days)->days();
    $refund = fn () => app(PosRefundService::class)->refund($sale->refresh(), $this->world->manager, 'Basi');

    if ($allowed) {
        $refund();
        expect($sale->refresh()->status)->toBe('refunded');
    } else {
        expect($refund)->toThrow(RuntimeException::class, 'Bolu Kukus')
            ->and($sale->refresh()->status)->toBe('completed');
    }
})->with(['besoknya' => [1, true], 'dua hari kemudian' => [2, false]]);

it('melarang mengubah baris barang titipan di transaksi', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $detail = $this->world->sell([[$chips, 2]])->details()->sole();

    expect(fn () => $detail->update(['quantity' => 1]))->toThrow(RuntimeException::class, 'barang titipan')
        ->and(fn () => $detail->refresh()->delete())->toThrow(RuntimeException::class, 'barang titipan');
});

it('memasukkan penjualan titipan ke uang tutup kasir sesuai uang yang diterima', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $this->world->sell([[$chips, 2]]);

    expect(app(PosShiftService::class)->summarize($this->world->shift)['expected_cash'])->toBe(24000.0);
});

it('mencatat jurnal gagal bila akun 2107 belum ada, lalu membuatnya saat dicoba ulang', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $account = ChartOfAccount::where('code', '2107')->sole();
    $account->update(['code' => '2107X']);

    $sale = $this->world->sell([[$chips, 1]]);
    $failure = JournalFailure::unresolved()->sole();
    expect($failure->reason)->toContain('2107')->and(JournalEntry::count())->toBe(0);

    $account->update(['code' => '2107']);
    expect(app(JournalFailureService::class)->retry($failure))->toBeTrue()
        ->and($this->world->journal($sale))->toHaveKey('2107');
});

it('membatalkan pemulihan seluruhnya bila stoknya sudah tidak cukup', function (bool $consigned) {
    $product = $consigned ? $this->world->product() : $this->world->ownProduct(stock: 3);

    if ($consigned) {
        $this->world->receive($product, 3);
    }

    $deleted = $this->world->sell([[$product, 2]]);
    $deleted->delete();
    $this->world->sell([[$product, 2]]);
    $this->actingAs($this->world->manager);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->world->cooperative->refresh(), isQuiet: true);

    // Pemulihan massal menangkap kesalahan tiap transaksi, jadi transaksinya sendiri yang harus batal utuh.
    Gate::before(fn (): bool => true);
    Livewire::test(ListPosTransactions::class)
        ->filterTable('trashed', false)
        ->callTableBulkAction(RestoreBulkAction::class, [$deleted])
        ->assertNotified();

    expect(PosTransaction::withTrashed()->find($deleted->id)->trashed())->toBeTrue()
        ->and($product->refresh()->stock_quantity)->toBe(1)
        ->and($this->world->layerTotal($product))->toBe(1);
})->with(['barang titipan' => true, 'barang koperasi' => false]);

it('tetap membukukan HPP barang koperasi yang dijual dengan diskon penuh', function () {
    $sale = $this->world->sell([[$this->world->ownProduct(), 1]], discount: '50.000');

    expect((float) $sale->total_amount)->toBe(0.0)
        ->and($this->world->journal($sale))->toEqual(['1111' => -40000.0, '5101' => 40000.0]);
});
