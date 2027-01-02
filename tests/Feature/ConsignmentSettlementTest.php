<?php

use App\Filament\Resources\PosTransactions\Pages\ViewPosTransaction;
use App\Filament\Resources\PosTransactions\RelationManagers\TransactionDetailsRelationManager;
use App\Livewire\Pos;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentReturn;
use App\Models\ConsignmentSettlement;
use App\Models\JournalEntry;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Services\Consignment\ConsignmentReportService;
use App\Services\Consignment\ConsignmentReturnService;
use App\Services\Consignment\ConsignmentSaleService;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Services\PosOfflineSyncService;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

/** Kriteria terima konsinyasi: hitung sisa, Retur Konsinyasi, dan pembayaran penitip. */
beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $this->settlements = app(ConsignmentSettlementService::class);
});

/** @param  array<string, mixed>  $quantities */
function countGoods(Product $product, array $quantities, string $reason = ConsignmentCount::REASON_PERIOD_END, ?int $expected = null): ConsignmentCount
{
    $service = app(ConsignmentCountService::class);

    return $service->record(test()->world->siti, $reason, [[
        'product_id' => $product->id,
        'expected' => $expected ?? $service->systemQuantity($product->refresh()),
        ...$quantities,
    ]], test()->world->clerk);
}

function payConsignor(float $amount, string $method = ConsignmentSettlement::METHOD_CASH, ?string $key = null): ConsignmentSettlement
{
    return test()->settlements->pay(test()->world->siti, $method, $amount, test()->world->treasurer, idempotencyKey: $key);
}

it('membayar Bu Siti sesuai contoh di PRD', function (array $prices, float $expected) {
    $chips = $this->world->product(prices: $prices);
    $this->world->receive($chips, 30);
    $this->world->sell([[$chips, 22]]);

    countGoods($chips, ['shelf' => 5, 'expired' => 2, 'lost' => 1]);

    expect($this->settlements->preview($this->world->siti)['amount'])->toBe($expected)
        ->and($chips->refresh()->stock_quantity)->toBe(0)
        ->and($this->world->layerTotal($chips))->toBe(0)
        ->and(ConsignmentReturn::sole()->only(['quantity', 'reason', 'status']))->toBe(['quantity' => 5, 'reason' => 'unsold', 'status' => 'waiting'])
        ->and($this->world->consignmentDebt())->toBe($expected);

    $settlement = payConsignor($expected);

    expect($this->world->journal($settlement))->toEqual(['1101' => -$expected, '2107' => $expected])
        ->and($this->world->consignmentDebt())->toBe(0.0)
        ->and($settlement->lines['items'][0])->toMatchArray(['sold_quantity' => 22, 'compensation_quantity' => 1, 'expired_quantity' => 2, 'returned_quantity' => 5])
        // Uang bendahara, bukan laci kasir.
        ->and(app(PosShiftService::class)->summarize($this->world->shift)['expected_cash'])->toBe(264000.0);
})->with([
    'selisih harga' => [[], 230000.0],
    'komisi 10%' => [['scheme' => 'percent', 'value' => 10], 248400.0],
]);

it('membukukan ganti rugi dan kelebihan, tetapi tidak kedaluwarsa atau rusak wajar', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    $wornOut = countGoods($chips, ['shelf' => 7, 'expired' => 1, 'damaged' => 2], ConsignmentCount::REASON_PAYOUT);
    expect($this->world->journal($wornOut))->toBe([]);

    $lost = countGoods($chips, ['shelf' => 5, 'lost' => 1, 'store_damaged' => 1], ConsignmentCount::REASON_PAYOUT);
    expect($this->world->journal($lost))->toEqual(['2107' => -20000.0, '5401' => 20000.0]);

    $found = countGoods($chips, ['shelf' => 6], ConsignmentCount::REASON_PAYOUT);
    expect($this->world->journal($found))->toEqual(['2107' => 10000.0, '5401' => -10000.0])
        ->and($chips->refresh()->stock_quantity)->toBe(6)
        ->and($this->world->layerTotal($chips))->toBe(6)
        ->and($this->settlements->preview($this->world->siti)['amount'])->toBe(10000.0);
});

it('menolak hitungan yang tidak cocok', function (array $quantities, ?int $expected, string $message) {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);

    expect(fn () => countGoods($chips, $quantities, expected: $expected))->toThrow(RuntimeException::class, $message);
    expect(ConsignmentCount::count())->toBe(0)->and($chips->refresh()->stock_quantity)->toBe(10);
})->with([
    'kekurangan tanpa sebab' => [['shelf' => 8], null, 'kurang 2 bungkus'],
    'sebab lebih banyak dari kekurangan' => [['shelf' => 9, 'lost' => 2], null, 'kurang 1 bungkus'],
    'sebab diisi padahal tidak kurang' => [['shelf' => 10, 'lost' => 1], null, 'harus dikosongkan'],
    'catatan berubah saat dihitung' => [['shelf' => 10], 9, 'berubah saat Anda menghitung'],
    'jumlah di rak kosong' => [['shelf' => ''], null, 'di rak belum benar'],
    'jumlah minus' => [['shelf' => -1], null, 'di rak belum benar'],
]);

it('membayar lebih awal tanpa mengembalikan sisa barang, tetapi tidak sebelum dihitung', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $this->world->sell([[$chips, 4]]);

    expect(fn () => payConsignor(40000))->toThrow(RuntimeException::class, 'belum dihitung');

    countGoods($chips, ['shelf' => 6, 'returned' => 1], ConsignmentCount::REASON_PAYOUT);
    expect($chips->refresh()->stock_quantity)->toBe(5)
        ->and(ConsignmentReturn::sole()->reason)->toBe('requested');

    // Yang terjual sesudah hitungan menunggu hitungan berikutnya.
    $this->world->sell([[$chips, 1]]);
    payConsignor(40000);
    expect((float) ConsignmentEntry::unpaid()->sum('amount'))->toBe(10000.0);
});

it('menahan pembayaran lebih awal untuk barang tanpa tanggal kedaluwarsa', function () {
    $basket = $this->world->product('Anyaman', ['category' => 'craft', 'unit' => 'buah']);
    $this->world->receive($basket, 3, null);

    expect(fn () => countGoods($basket, ['shelf' => 3], ConsignmentCount::REASON_PAYOUT))->toThrow(RuntimeException::class, 'akhir periode');
    countGoods($basket, ['shelf' => 3]);
    expect($basket->refresh()->stock_quantity)->toBe(0);
});

it('memotong retur pembeli atas hak yang sudah dibayar dari pembayaran berikutnya', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $sale = $this->world->sell([[$chips, 2]]);
    countGoods($chips, ['shelf' => 8], ConsignmentCount::REASON_PAYOUT);
    payConsignor(20000);

    app(PosRefundService::class)->refund($sale, $this->world->manager, 'Tidak jadi');
    expect(fn () => payConsignor(-20000))->toThrow(RuntimeException::class, 'dikurangkan dari pembayaran berikutnya');

    $this->world->sell([[$chips, 5]]);
    countGoods($chips, ['shelf' => 5], ConsignmentCount::REASON_PAYOUT);
    $due = $this->settlements->preview($this->world->siti);

    expect($due)->toMatchArray(['sold' => 50000.0, 'deduction' => 20000.0, 'amount' => 30000.0]);
    payConsignor(30000);
    expect($this->world->consignmentDebt())->toBe(0.0);
});

it('mengurus penjualan offline yang melebihi stok saat dihitung', function (int $shelf, array $causes, float $expected) {
    $chips = $this->world->product();
    $this->world->receive($chips, 3);
    app(PosOfflineSyncService::class)->store($this->world->manager, [
        'uuid' => (string) Str::uuid(), 'number' => 'OFF-1', 'created_at' => now()->getTimestampMs(),
        'payment_method_id' => $this->world->cash->id, 'discount_amount' => 0, 'cash_received' => 60000,
        'items' => [['product_id' => $chips->id, 'product_unit_id' => null, 'quantity' => 5, 'unit_price' => 12000]],
    ]);
    // Dititipkan lagi 10 sebelum dihitung: catatannya 10 − 2 = 8.
    $this->world->receive($chips, 10);
    expect(app(ConsignmentCountService::class)->systemQuantity($chips->refresh()))->toBe(8);

    countGoods($chips, ['shelf' => $shelf, ...$causes], ConsignmentCount::REASON_PAYOUT);

    expect($chips->refresh()->stock_quantity)->toBe($shelf)
        ->and($this->world->layerTotal($chips))->toBe($shelf)
        ->and($this->settlements->preview($this->world->siti)['amount'])->toBe($expected)
        ->and($this->world->consignmentDebt())->toBe($expected);
})->with([
    'cocok' => [8, [], 50000.0],
    'kurang satu' => [7, ['lost' => 1], 60000.0],
    'dua titipan lupa dicatat' => [10, [], 30000.0],
]);

it('membuat satu pembayaran walau dibayar dua kali', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5);
    $this->world->sell([[$chips, 2]]);
    countGoods($chips, ['shelf' => 3]);

    expect(payConsignor(20000, key: 'k1')->id)->toBe(payConsignor(20000, key: 'k1')->id)
        ->and(fn () => payConsignor(20000, key: 'k2'))->toThrow(RuntimeException::class, 'Tidak ada hak penitip')
        ->and(ConsignmentSettlement::count())->toBe(1);
});

it('menolak bila jumlah yang dilihat bendahara sudah berubah', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5);
    $this->world->sell([[$chips, 2]]);
    countGoods($chips, ['shelf' => 3]);

    expect(fn () => payConsignor(10000))->toThrow(RuntimeException::class, 'berubah menjadi Rp20.000');
});

it('memasukkan hak ke Simpanan Sukarela tanpa kas dan menariknya lagi saat dibatalkan', function () {
    SavingType::create(['cooperative_id' => $this->world->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'SS', 'is_active' => true]);
    $chips = $this->world->product();
    $this->world->receive($chips, 5);
    $this->world->sell([[$chips, 2]]);
    countGoods($chips, ['shelf' => 3]);

    $settlement = payConsignor(20000, ConsignmentSettlement::METHOD_SAVING_DEPOSIT);
    $account = SavingAccount::where('member_id', $this->world->sitiMember->id)->sole();
    expect((float) $account->balance)->toBe(20000.0)
        ->and($this->world->journal($settlement))->toEqual(['2101' => -20000.0, '2107' => 20000.0])
        ->and($this->world->journal($settlement->savingTransaction))->toBe([]);

    $this->settlements->cancel($settlement, 'Salah orang', $this->world->treasurer);
    expect((float) $account->refresh()->balance)->toBe(0.0)
        ->and($this->world->journal($settlement))->toBe([])
        ->and($this->settlements->preview($this->world->siti)['amount'])->toBe(20000.0)
        ->and($this->world->consignmentDebt())->toBe(20000.0);

    $again = payConsignor(20000, ConsignmentSettlement::METHOD_SAVING_DEPOSIT);
    $account->refresh()->update(['balance' => 5000]);
    expect(fn () => $this->settlements->cancel($again, 'Salah', $this->world->treasurer))->toThrow(RuntimeException::class, 'sudah ditarik')
        ->and($again->refresh()->status)->toBe('paid');
});

it('membatasi hitung, bayar, dan pembatalan menurut peran', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5);
    $this->world->sell([[$chips, 2]]);
    $count = fn ($user) => app(ConsignmentCountService::class)->record($this->world->siti, 'period_end', [['product_id' => $chips->id, 'expected' => 3, 'shelf' => 3]], $user);

    expect(fn () => $count($this->world->treasurer))->toThrow(RuntimeException::class, 'tidak memiliki izin');
    $count($this->world->clerk);
    expect(fn () => $this->settlements->pay($this->world->siti, 'cash', 20000, $this->world->manager))->toThrow(RuntimeException::class, 'tidak memiliki izin');
    $settlement = payConsignor(20000);
    expect(fn () => $this->settlements->cancel($settlement, 'x', $this->world->manager))->toThrow(RuntimeException::class, 'tidak memiliki izin')
        ->and(fn () => app(ConsignmentReturnService::class)->record($chips, 1, 'requested', $this->world->treasurer))->toThrow(RuntimeException::class, 'tidak memiliki izin');
});

it('mencatat retur langsung dari kasir tanpa mengubah hak dan tanpa jurnal', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5, '+3 days');
    $service = app(ConsignmentReturnService::class);

    $return = $service->record($chips, 2, 'near_expiry', $this->world->manager);
    expect($chips->refresh()->stock_quantity)->toBe(3)
        ->and($this->world->layerTotal($chips))->toBe(3)
        ->and(ConsignmentEntry::count())->toBe(0)
        ->and($this->world->journal($return))->toBe([])
        ->and(fn () => $service->record($chips, 9, 'near_expiry', $this->world->manager))->toThrow(RuntimeException::class, 'hanya 3 bungkus')
        ->and(fn () => $service->record($chips, 1, 'expired', $this->world->manager))->toThrow(RuntimeException::class, 'hanya 0 bungkus');
});

it('mengeluarkan barang yang tidak diambil setelah batasnya', function () {
    $service = app(ConsignmentReturnService::class);
    $chips = $this->world->product();
    $cake = $this->world->product('Bolu', ['category' => 'wet_food']);
    $this->world->receive($chips, 5);
    $this->world->receive($cake, 5, 'today');
    $return = $service->record($chips, 2, 'requested', $this->world->manager);
    $wet = $service->record($cake, 2, 'requested', $this->world->manager);

    expect(fn () => $service->discard($return, $this->world->manager))->toThrow(RuntimeException::class, 'Beri tahu penitip terlebih dahulu');
    $service->markNotified($return, $this->world->manager);
    $this->travel(13)->days();
    expect(fn () => $service->discard($return, $this->world->manager))->toThrow(RuntimeException::class, 'baru boleh dikeluarkan');
    $this->travel(1)->days(); // Hari terakhir masih milik penitip.
    expect(fn () => $service->discard($return, $this->world->manager))->toThrow(RuntimeException::class, 'baru boleh dikeluarkan');
    $this->travel(1)->days();
    expect($service->discard($return, $this->world->manager)->status)->toBe('discarded')
        ->and($service->discard($wet, $this->world->manager)->status)->toBe('discarded')
        ->and(fn () => $service->markPickedUp($return, $this->world->manager))->toThrow(RuntimeException::class, 'sudah selesai');
});

it('menahan penitip keluar dan fitur dimatikan sampai titipannya selesai', function () {
    $access = app(ConsignmentAccess::class);
    $chips = $this->world->product();
    $this->world->receive($chips, 2);
    $siti = $this->world->sitiMember;

    expect($access->memberObligation($siti->id))->toContain('barang titipannya')
        ->and(fn () => $siti->delete())->toThrow(RuntimeException::class, 'belum bisa dihapus')
        ->and(fn () => $access->setEnabled($this->world->cooperative, false))->toThrow(RuntimeException::class, 'masih ada barang titipan');

    $this->world->sell([[$chips, 2]]);
    expect($access->memberObligation($siti->id))->toContain('Rp20.000 belum dibayar');

    countGoods($chips, ['shelf' => 0]);
    payConsignor(20000);
    expect($access->memberObligation($siti->id))->toBeNull();
    $access->setEnabled($this->world->cooperative, false);
    expect($access->enabledFor($this->world->cooperative->id))->toBeFalse();
});

it('menampilkan peringatan kedaluwarsa menurut hari peringatan tiap barang', function () {
    $chips = $this->world->product();
    $nuts = $this->world->product('Kacang', ['expiry_alert_days' => 14]);
    $this->world->receive($chips, 5, '+8 days');
    $this->world->receive($nuts, 5, '+14 days');
    $report = app(ConsignmentReportService::class);

    expect($report->nearExpiry($this->world->cooperative->id)->map(fn ($row) => [$row['product']->name, $row['days_left'], $row['quantity']])->all())->toBe([['Kacang', 14, 5]]);
    $this->travel(1)->days();
    expect($report->nearExpiry($this->world->cooperative->id)->pluck('days_left')->all())->toBe([7, 13]);
});

it('menghitung jadwal hitung sisa dan mencocokkan akun 2107', function () {
    $this->travelTo('2026-12-23 09:00:00');
    $chips = $this->world->product();
    $this->world->receive($chips, 5);
    $report = app(ConsignmentReportService::class);
    $due = fn () => $report->countDueDates([$chips->refresh()])[$chips->id]->toDateString();

    expect($due())->toBe('2026-12-27');
    $this->world->sell([[$chips, 2]]);
    countGoods($chips, ['shelf' => 3], ConsignmentCount::REASON_PAYOUT);
    expect($due())->toBe('2026-12-27');
    $this->travelTo('2026-12-27 17:00:00');
    countGoods($chips, ['shelf' => 3]);
    $this->travelTo('2026-12-27 17:30:00');
    $this->world->receive($chips, 5);
    $this->travelTo('2026-12-28 08:00:00');
    // Titipan yang masuk di hari terakhir ikut periode berikutnya.
    expect($due())->toBe('2027-01-03')
        ->and($report->reconciliation($this->world->cooperative->id))->toBe(['ledger' => 20000.0, 'draft' => 20000.0, 'unpaid' => 20000.0, 'difference' => 0.0])
        ->and($report->consignors($this->world->cooperative->id)->sole()->last_counted_at)->toBe('2026-12-27 17:00:00');
});

it('tidak mengulang rincian lama setelah pembayaran sebelumnya dibatalkan lalu dibayar lagi', function () {
    $service = app(ConsignmentSettlementService::class);
    $chips = $this->world->product();
    $this->world->receive($chips, 20);
    $count = fn (int $shelf, int $expired) => app(ConsignmentCountService::class)->record($this->world->siti, 'payout', [[
        'product_id' => $chips->id, 'expected' => $chips->refresh()->stock_quantity, 'shelf' => $shelf, 'expired' => $expired,
    ]], $this->world->manager);
    $pay = fn () => $service->pay($this->world->siti, 'cash', $service->preview($this->world->siti)['amount'], $this->world->treasurer);

    $this->world->sell([[$chips, 2]]);
    $count(15, 3);
    $first = $pay();
    $this->world->sell([[$chips, 1]]);
    $count(12, 2);
    $pay();
    $service->cancel($first, 'Salah catat', $this->world->treasurer);
    $pay();

    $this->world->sell([[$chips, 1]]);
    $count(11, 0);

    expect(collect($service->preview($this->world->siti)['items'])->sum('expired_quantity'))->toBe(0);
});

it('menolak jumlah di rak yang tidak masuk akal dengan pesan biasa', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 5);

    expect(fn () => app(ConsignmentCountService::class)->record($this->world->siti, 'payout', [
        ['product_id' => $chips->id, 'expected' => 5, 'shelf' => '900000000'],
    ], $this->world->manager))->toThrow(RuntimeException::class, 'terlalu besar');
});

it('menulis sebab tiap selisih di bukti bayar', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 30);
    $this->world->sell([[$chips, 20]]);
    app(ConsignmentCountService::class)->record($this->world->siti, 'payout', [[
        'product_id' => $chips->id, 'expected' => 10, 'shelf' => 3, 'lost' => 1, 'store_damaged' => 2, 'expired' => 1, 'damaged' => 3,
    ]], $this->world->manager);
    $settlement = app(ConsignmentSettlementService::class)->pay($this->world->siti, 'cash', 230000, $this->world->treasurer);
    $text = preg_replace('/ +/', ' ', implode("\n", app(ConsignmentDocumentBuilder::class)->settlement($settlement)['lines']));

    expect($text)->toContain('Hilang 1 bungkus', 'Rusak krn toko 2 bungkus', 'Kedaluwarsa 1 bungkus', 'Rusak wajar 3 bungkus');
});

it('tidak menelan tabrakan database saat membuat jurnal retur', function () {
    // Database membatalkan seluruh transaksi saat tabrakan; bila galatnya ditelan, sisanya tersimpan sebagian.
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $sale = $this->world->sell([[$chips, 2]]);
    JournalEntry::creating(fn () => throw new PDOException('Deadlock found when trying to get lock'));

    expect(fn () => app(PosRefundService::class)->refund($sale, $this->world->manager, 'uji'))->toThrow(PDOException::class, 'Deadlock found');
});

it('menampilkan berat barang timbangan di rincian transaksi', function () {
    $chili = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true], ['value' => 40000, 'selling_price' => 50000]);
    $this->world->receive($chili, '3,5');
    $this->actingAs($this->world->manager);
    Livewire::test(Pos::class)
        ->callAction('weighProduct', ['weight' => '1,25'], ['product' => $chili->id])
        ->set('payment_method_id', $this->world->cash->id)
        ->set('cash_received', '62.500')
        ->call('checkout')
        ->assertHasNoErrors();
    $sale = PosTransaction::query()->latest('id')->firstOrFail();
    $detail = $sale->details()->sole();

    Livewire::test(TransactionDetailsRelationManager::class, ['ownerRecord' => $sale, 'pageClass' => ViewPosTransaction::class])
        ->assertTableColumnHasDescription('quantity', '1,25 kg', $detail);
});

it('tidak menaruh kelebihan di rak ke setoran yang sudah dibatalkan', function () {
    $chips = $this->world->product('Keripik Pisang');
    $good = $this->world->receive($chips, 10, '+20 days')->items->sole();
    $wrong = $this->world->receive($chips, 99, 'today');
    app(ConsignmentReceivingService::class)->cancel($wrong, 'Salah catat', $this->world->clerk);

    app(ConsignmentCountService::class)->record($this->world->siti, ConsignmentCount::REASON_PAYOUT, [
        ['product_id' => $chips->id, 'expected' => 10, 'shelf' => 12],
    ], $this->world->clerk);
    $this->travel(1)->days();

    expect(ProductStockLayer::where('consignment_receipt_item_id', $good->id)->sole()->quantity_remaining)->toBe(12)
        ->and(app(ConsignmentSaleService::class)->sellableQuantity($chips->refresh()))->toBe(12);
});

it('tidak mengubah tanggal bayar saat pembayaran dibatalkan di versi database mana pun', function () {
    // Tanpa nilai bawaan, MariaDB lama memperbarui kolom ini sendiri setiap kali barisnya diubah.
    $column = collect(Schema::getColumns('consignment_settlements'))->firstWhere('name', 'paid_at');

    expect($column['default'])->not->toBeNull();
});
