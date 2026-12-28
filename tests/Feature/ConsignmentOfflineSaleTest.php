<?php

use App\Livewire\Pos;
use App\Models\ConsignmentEntry;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\PosOfflineSyncService;
use App\Services\PosRefundService;
use App\Support\ConcurrentUpdate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

/** Barang titipan di kasir offline dan barang timbangan. */
beforeEach(function () {
    $this->world = ConsignmentWorld::create();
});

/**
 * @param  list<array{0: Product, 1: int, 2: int, 3?: int}>  $lines  [barang, jumlah, harga, berat dalam gram]
 */
function syncOffline(array $lines, int $discount = 0, ?Carbon $soldAt = null): PosTransaction
{
    return app(PosOfflineSyncService::class)->store(test()->world->manager, [
        'uuid' => (string) Str::uuid(),
        'number' => 'OFF-1',
        'created_at' => ($soldAt ?? now())->getTimestampMs(),
        'payment_method_id' => test()->world->cash->id,
        'discount_amount' => $discount,
        'cash_received' => 1_000_000,
        'items' => array_map(fn (array $line): array => [
            'product_id' => $line[0]->id,
            'product_unit_id' => ProductUnit::where('product_id', $line[0]->id)->where('is_default', true)->value('id'),
            'quantity' => $line[1],
            'unit_price' => $line[2],
            'weight_grams' => $line[3] ?? null,
        ], $lines),
    ])['transaction'];
}

it('mencatat hak penitip begitu penjualan offline terkirim', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = syncOffline([[$chips, 2, 12000]]);

    expect($this->world->journal($sale))->toEqual(['1101' => 24000.0, '2107' => -20000.0, '4110' => -4000.0])
        ->and($chips->refresh()->stock_quantity)->toBe(8)
        ->and($sale->review_note)->toBeNull();
});

it('memakai harga dasar yang berlaku saat barang dijual, bukan saat datanya terkirim', function () {
    $this->travelTo(now()->subDay());
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $soldAt = now()->addHour();
    $this->travelBack();

    $service = app(ConsignmentProductService::class);
    $service->changePrices($chips, [...$service->currentPrices($chips), 'value' => 11000, 'selling_price' => 14000], $this->world->manager);

    $sale = syncOffline([[$chips, 1, 12000]], soldAt: Carbon::instance($soldAt));

    expect((float) ConsignmentEntry::sole()->amount)->toBe(10000.0)
        ->and($sale->review_note)->toContain('harga master');
});

it('menandai transaksi saat stok titipan kurang dan menyimpan kelebihannya tanpa setoran asal', function () {
    $chips = $this->world->product();
    $item = $this->world->receive($chips, 3)->items->sole();

    $sale = syncOffline([[$chips, 5, 12000]]);

    expect($sale->review_note)->toContain('Stok titipan «Keripik Singkong» kurang 2 bungkus')
        ->and($chips->refresh()->stock_quantity)->toBe(0)
        ->and($this->world->layerTotal($chips))->toBe(0)
        ->and(ConsignmentEntry::orderBy('id')->get()->map(fn ($e) => [$e->consignment_receipt_item_id, $e->quantity, (float) $e->amount])->all())
        ->toBe([[$item->id, 3, 30000.0], [null, 2, 20000.0]]);

    // Retur sebelum dihitung hanya mengembalikan yang tadinya benar-benar mengurangi stok.
    app(PosRefundService::class)->refund($sale, $this->world->manager, 'Batal');
    expect($chips->refresh()->stock_quantity)->toBe(3)
        ->and($this->world->layerTotal($chips))->toBe(3)
        ->and((int) ConsignmentEntry::sum('quantity'))->toBe(0)
        ->and((float) ConsignmentEntry::sum('amount'))->toBe(0.0);
});

it('menanggungkan diskon offline yang melewati hak penitip ke koperasi dan menandainya', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = syncOffline([[$chips, 1, 12000]], discount: 2500);

    expect($this->world->journal($sale))->toEqual(['1101' => 9500.0, '2107' => -10000.0, '4110' => 500.0])
        ->and($sale->review_note)->toContain('Paling banyak Rp2.000')->toContain('ditanggung koperasi');
});

it('menjual 1,25 kg seharga Rp15.000 per timbangan di kasir', function () {
    $chili = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true]);
    $this->world->receive($chili, '10,5');
    test()->actingAs($this->world->manager);

    expect($chili->refresh()->stock_quantity)->toBe(10500)->and($chili->unit)->toBe('kg');

    Livewire::test(Pos::class)
        ->call('addToOrder', $chili->id)
        ->assertActionMounted('weighProduct')
        ->setActionData(['weight' => '1,25'])
        ->callMountedAction()
        ->call('addToOrder', $chili->id)
        ->setActionData(['weight' => '0,5'])
        ->callMountedAction()
        ->assertSet('grand_total', 21000.0)
        ->set('payment_method_id', $this->world->cash->id)
        ->set('cash_received', '21.000')
        ->call('checkout')
        ->assertSet('showConfirmationModal', true);

    $detail = PosTransactionDetail::orderBy('id')->first();
    expect($detail->only(['quantity', 'conversion_factor', 'unit_label']))->toBe(['quantity' => 1, 'conversion_factor' => 1250, 'unit_label' => '1,25 kg'])
        ->and((float) $detail->subtotal)->toBe(15000.0)
        ->and((float) ConsignmentEntry::orderBy('id')->first()->amount)->toBe(12500.0)
        ->and($chili->refresh()->stock_quantity)->toBe(8750);
});

it('menolak berat yang bukan angka atau melebihi sisa', function (string $weight, string $message) {
    $chili = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true]);
    $this->world->receive($chili, '2');
    test()->actingAs($this->world->manager);

    Livewire::test(Pos::class)
        ->call('addToOrder', $chili->id)
        ->setActionData(['weight' => $weight])
        ->callMountedAction()
        ->assertNotified('Berat belum bisa dipakai')
        ->assertSet('order_items', []);
})->with([['dua', 'angka'], ['0', 'angka'], ['2,001', 'melebihi']]);

it('menerima penjualan timbangan dari kasir offline', function () {
    $chili = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true]);
    $this->world->receive($chili, '10');

    $sale = syncOffline([[$chili, 1, 15000, 1250]]);

    expect($sale->details()->sole()->unit_label)->toBe('1,25 kg')
        ->and((float) $sale->total_amount)->toBe(15000.0)
        ->and($sale->review_note)->toBeNull()
        ->and($chili->refresh()->stock_quantity)->toBe(8750)
        ->and((float) ConsignmentEntry::sole()->amount)->toBe(12500.0);
});

it('tetap membukukan utang ke penitip bila penjualan offline terkirim dengan diskon penuh', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $sale = syncOffline([[$chips, 1, 12000]], discount: 12000);

    expect((float) $sale->total_amount)->toBe(0.0)
        ->and($this->world->journal($sale))->toEqual(['2107' => -10000.0, '4110' => 10000.0])
        ->and($sale->review_note)->toContain('ditanggung koperasi')->not->toContain('Jurnal');
});

it('meminta perangkat mengirim ulang, bukan menolak, saat database sedang sibuk', function () {
    $error = new QueryException('mysql', 'select 1', [], new PDOException('Record has changed since last read in table'));
    $this->mock(PosOfflineSyncService::class)->shouldReceive('store')->andThrow($error);
    $this->actingAs($this->world->manager);
    $unit = ProductUnit::where('product_id', $this->world->ownProduct()->id)->firstOrFail();

    $this->postJson(route('pos.offline-transactions.store'), [
        'uuid' => (string) Str::uuid(), 'number' => 'OFF-1', 'created_at' => now()->getTimestampMs(),
        'payment_method_id' => $this->world->cash->id, 'cash_received' => 50000,
        'items' => [['product_id' => $unit->product_id, 'product_unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 50000]],
    ])->assertServerError();
    expect(ConcurrentUpdate::messageFor($error))->toBe('Datanya sedang diubah orang lain pada saat yang sama. Coba lagi.');
});
