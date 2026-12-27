<?php

use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentTerm;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReceivingService;
use Tests\Support\ConsignmentWorld;

beforeEach(function () {
    $this->world = ConsignmentWorld::create();
});

it('menerima 30 bungkus: stok titipan 30, tanpa jurnal, stok koperasi tidak berubah', function () {
    $rice = $this->world->ownProduct();
    $chips = $this->world->product();

    $receipt = $this->world->receive($chips, 30);
    $item = $receipt->items->sole();

    expect($chips->refresh()->stock_quantity)->toBe(30)
        ->and($this->world->layerTotal($chips))->toBe(30)
        ->and($rice->refresh()->stock_quantity)->toBe(50)
        ->and(JournalEntry::count())->toBe(0)
        ->and($receipt->receipt_number)->toStartWith('TTP')
        ->and((float) $item->payable_per_unit)->toBe(10000.0)
        ->and((float) $item->selling_price)->toBe(12000.0)
        ->and($item->expires_on->toDateString())->toBe(now()->addDays(30)->toDateString());

    $movement = StockMovement::where('product_id', $chips->id)->sole();
    expect($movement->type)->toBe(StockMovement::TYPE_CONSIGN_IN)
        ->and($movement->balance_after)->toBe(30)
        ->and($movement->reference_number)->toBe($receipt->receipt_number);
});

it('membuat kode barang sendiri bila tidak punya barcode dan menolak barcode yang sudah dipakai', function () {
    $chips = $this->world->product();

    expect($chips->barcode)->toMatch('/^\d{13}$/')
        ->and($chips->sku)->not->toBeEmpty()
        ->and((float) $chips->purchase_price)->toBe(0.0)
        ->and(fn () => $this->world->product('Keripik Bu Ani', ['barcode' => $chips->barcode], consignor: $this->world->member('Ani')))
        ->toThrow(RuntimeException::class, 'sudah dipakai Keripik Singkong');
});

it('menyimpan tombol simpan yang tertekan dua kali sebagai satu titipan', function () {
    $chips = $this->world->product();
    $receive = fn (): ConsignmentReceipt => app(ConsignmentReceivingService::class)->receive(
        $this->world->siti,
        [['product_id' => $chips->id, 'quantity' => 10, 'expires_on' => now()->addDays(20)->toDateString()]],
        $this->world->clerk,
        idempotencyKey: 'kunci-1',
    );

    expect($receive()->id)->toBe($receive()->id)
        ->and($chips->refresh()->stock_quantity)->toBe(10);
});

it('menolak titipan yang belum memenuhi aturan', function (array $product, mixed $quantity, ?string $expiresOn, string $message) {
    $goods = $this->world->product('Barang Uji', $product);

    expect(fn () => $this->world->receive($goods, $quantity, $expiresOn))->toThrow(RuntimeException::class, $message);
    expect($goods->refresh()->stock_quantity)->toBe(0)
        ->and(ConsignmentReceipt::count())->toBe(0);
})->with([
    'makanan tanpa tanggal kedaluwarsa' => [[], 5, null, 'Tanggal kedaluwarsa Barang Uji belum diisi'],
    'sudah kedaluwarsa' => [[], 5, '-1 day', 'sudah lewat'],
    'tahan lebih dari 7 hari tanpa SPP-IRT' => [['food_permit_number' => null], 5, '+8 days', 'SPP-IRT'],
    'jumlah pecahan untuk barang per bungkus' => [[], '1,5', '+5 days', 'Jumlah Barang Uji belum benar'],
    'jumlah nol' => [[], 0, '+5 days', 'Jumlah Barang Uji belum benar'],
]);

it('menerima makanan rumahan yang tahan sampai 7 hari tanpa SPP-IRT dan kerajinan tanpa tanggal', function () {
    $cake = $this->world->product('Bolu Kukus', ['category' => 'wet_food', 'food_permit_number' => null]);
    $basket = $this->world->product('Anyaman', ['category' => 'craft', 'unit' => 'buah', 'food_permit_number' => null]);

    $this->world->receive($cake, 5, '+7 days');
    $this->world->receive($basket, 2, null);

    expect($cake->refresh()->stock_quantity)->toBe(5)
        ->and($cake->expiry_alert_days)->toBe(0)
        ->and($basket->refresh()->stock_quantity)->toBe(2)
        ->and($basket->type)->toBe('general');
});

it('hanya menerima titipan dari anggota aktif atas barangnya sendiri', function () {
    $chips = $this->world->product();
    $ani = $this->world->member('Ani');
    $receive = fn ($member) => app(ConsignmentReceivingService::class)->receive(
        $member,
        [['product_id' => $chips->id, 'quantity' => 1, 'expires_on' => now()->addDays(5)->toDateString()]],
        $this->world->manager,
    );

    expect(fn () => $receive($ani))->toThrow(RuntimeException::class, 'bukan milik penitip ini');

    $this->world->siti->update(['membership_status' => 'inactive']);
    expect(fn () => $receive($this->world->siti))->toThrow(RuntimeException::class, 'anggota aktif')
        ->and(fn () => $this->world->product('Barang Baru'))->toThrow(RuntimeException::class, 'anggota aktif');
});

it('menolak harga mana pun yang lebih rendah dari hak penitip', function (array $prices, string $message) {
    expect(fn () => $this->world->product(prices: $prices))->toThrow(RuntimeException::class, $message);
    expect(Product::consigned()->count())->toBe(0);
})->with([
    'harga jual' => [['selling_price' => 9000], 'Harga jual Rp9.000 lebih rendah dari hak penitip Rp10.000'],
    'harga anggota' => [['member_selling_price' => 9500], 'untuk anggota Rp9.500 lebih rendah'],
    'harga bertingkat' => [['tiers' => [['min_quantity' => 10, 'price' => 9900]]], 'Harga beli 10 atau lebih Rp9.900 lebih rendah'],
    'harga bertingkat anggota' => [['tiers' => [['min_quantity' => 10, 'price' => 11000, 'member_price' => 9900]]], 'untuk anggota Rp9.900 lebih rendah'],
    'satuan lain' => [['extra_units' => [['label' => 'Dus isi 12', 'conversion_factor' => 12, 'selling_price' => 119000]]], 'Harga Dus isi 12 Rp119.000 lebih rendah dari hak penitip Rp120.000'],
    'komisi 100%' => [['scheme' => 'percent', 'value' => 100], 'Komisi terlalu besar'],
    'komisi rupiah sebesar harga jual' => [['scheme' => 'nominal', 'value' => 12000], 'tidak mendapat apa-apa'],
    'harga dasar kosong' => [['value' => 0], 'Harga dasar penitip belum diisi'],
]);

it('mencatat setiap perubahan harga beserta pengubahnya dan membiarkan riwayat lama', function () {
    $chips = $this->world->product(prices: ['extra_units' => [['label' => 'Dus isi 12', 'unit' => 'dus', 'conversion_factor' => 12, 'selling_price' => 140000]]]);
    $service = app(ConsignmentProductService::class);
    $dus = $chips->units()->where('conversion_factor', 12)->sole();

    $prices = $service->currentPrices($chips);
    $service->changePrices($chips, $prices, $this->world->manager);
    expect(ConsignmentTerm::count())->toBe(1);

    $prices['value'] = 10500;
    $prices['selling_price'] = 13000;
    $prices['extra_units'][0]['selling_price'] = 150000;
    $service->changePrices($chips->refresh(), $prices, $this->world->manager);

    $terms = ConsignmentTerm::orderBy('id')->get();
    expect($terms)->toHaveCount(2)
        ->and((float) $terms[0]->value)->toBe(10000.0)
        ->and((float) $terms[1]->value)->toBe(10500.0)
        ->and($terms[1]->changed_by)->toBe($this->world->manager->id)
        ->and((float) $chips->refresh()->selling_price)->toBe(13000.0)
        // Nomor satuan tetap, supaya kasir offline yang belum terkirim masih mengenalinya.
        ->and((float) $dus->refresh()->selling_price)->toBe(150000.0)
        ->and($terms[0]->normalPriceForUnit($dus->id))->toBe(140000.0);

    $prices['extra_units'] = [];
    $service->changePrices($chips, $prices, $this->world->manager);
    expect($dus->refresh()->is_active)->toBeFalse();
});

it('membatasi pengaturan harga dan penerimaan menurut peran', function () {
    $chips = $this->world->product();
    $service = app(ConsignmentProductService::class);
    $receive = fn ($user) => app(ConsignmentReceivingService::class)->receive(
        $this->world->siti,
        [['product_id' => $chips->id, 'quantity' => 1, 'expires_on' => now()->addDays(5)->toDateString()]],
        $user,
    );

    expect(fn () => $service->changePrices($chips, $service->currentPrices($chips), $this->world->clerk))->toThrow(RuntimeException::class, 'tidak punya izin')
        ->and(fn () => $receive($this->world->treasurer))->toThrow(RuntimeException::class, 'tidak punya izin')
        ->and($receive($this->world->clerk)->received_by)->toBe($this->world->clerk->id);
});

it('membatalkan titipan yang salah catat selama barangnya masih utuh', function () {
    $chips = $this->world->product();
    $service = app(ConsignmentReceivingService::class);
    $wrong = $this->world->receive($chips, 300);
    $right = $this->world->receive($chips, 30);

    $service->cancel($wrong, 'Salah ketik jumlah', $this->world->clerk);
    expect($chips->refresh()->stock_quantity)->toBe(30)
        ->and($this->world->layerTotal($chips))->toBe(30)
        ->and($wrong->refresh()->isCancelled())->toBeTrue()
        ->and(fn () => $service->cancel($wrong, 'Lagi', $this->world->clerk))->toThrow(RuntimeException::class, 'sudah dibatalkan');

    $this->world->sell([[$chips, 1]]);
    expect(fn () => $service->cancel($right, 'Salah', $this->world->clerk))->toThrow(RuntimeException::class, 'sudah ada yang terjual');
});

it('tidak menghapus barang yang pernah dititipkan dan tidak menonaktifkan yang masih ada stoknya', function () {
    $chips = $this->world->product();
    $this->world->receive($chips, 3);

    expect(fn () => $chips->delete())->toThrow(RuntimeException::class, 'tidak bisa dihapus')
        ->and(fn () => app(ConsignmentProductService::class)->setActive($chips, false, $this->world->manager))->toThrow(RuntimeException::class, 'masih ada 3 bungkus');
});

it('menolak titipan bila fiturnya belum dinyalakan', function () {
    $chips = $this->world->product();
    $this->world->cooperative->forceFill(['consignment_enabled' => false])->save();

    expect(fn () => $this->world->receive($chips, 1))->toThrow(RuntimeException::class, 'belum dinyalakan');
});
