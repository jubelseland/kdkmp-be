<?php

declare(strict_types=1);

use App\Filament\Resources\Consignments\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Consignments\Suppliers\Pages\ServeConsignor;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReturn;
use App\Models\ConsignmentSettlement;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentReportService;
use App\Services\Consignment\ConsignmentReturnService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Rabu; akhir periode barang mingguan adalah hari Minggu.
    $this->travelTo('2026-12-23 09:00:00');
    $this->world = ConsignmentWorld::create();
    $this->open = function (User $user): void {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->world->cooperative->refresh(), isQuiet: true);
    };
    $this->serve = function (User $user, ?Supplier $supplier = null): Testable {
        ($this->open)($user);

        return Livewire::test(ServeConsignor::class, ['record' => ($supplier ?? $this->world->siti)->id]);
    };
    /** Titip, jual, lalu lewati akhir minggu supaya waktunya dihitung. */
    $this->stockDue = function (int $received = 20, int $sold = 5): Product {
        $product = $this->world->product();
        $this->world->receive($product, $received);
        $this->world->sell([[$product, $sold]]);
        $this->travelTo('2026-12-28 09:00:00');

        return $product->refresh();
    };
    $this->tasks = fn (): array => app(ConsignmentReportService::class)->tasks($this->world->cooperative->id)
        ->map(fn (array $task): array => [$task['supplier']->name, $task['due'], $task['closing'], $task['payable'], $task['returns']])->all();
});

it('menjalankan satu kunjungan penuh: hitung, ambil retur, bayar, lalu titip lagi', function () {
    $product = ($this->stockDue)();
    expect(($this->tasks)())->toBe([['Siti Aminah', 1, 0, 0.0, 0]]);

    ($this->serve)($this->world->clerk)
        ->assertSee(['Terjual 5, sisa menurut catatan 15', 'Menunggu hasil hitungan', 'Pembayaran dilakukan oleh Bendahara.'])
        ->set("shelf.{$product->id}", '13')
        ->assertSee('Kurang 2 bungkus. Pilih penyebabnya:')
        ->assertSeeHtml('Penyebab: Pilih penyebab')
        ->set("causes.{$product->id}", 'lost')
        ->assertSeeHtml('Penyebab: Hilang')
        ->call('saveCount')
        ->assertHasNoErrors()
        ->assertSee(['Hasil hitungan tersimpan. Sisa barang dicatat sebagai retur. Ganti rugi Rp20.000 ditambahkan ke pembayaran.', 'Barang retur belum diambil', 'Rp70.000']);

    $item = ConsignmentCount::sole()->items->sole();
    expect(ConsignmentCount::sole()->reason)->toBe(ConsignmentCount::REASON_PERIOD_END)
        ->and([$item->shelf_quantity, $item->lost_quantity, $item->sold_quantity, $item->returned_quantity])->toBe([13, 2, 5, 13])
        ->and($product->refresh()->stock_quantity)->toBe(0)
        ->and(($this->tasks)())->toBe([['Siti Aminah', 0, 0, 70000.0, 1]]);

    ($this->serve)($this->world->clerk)
        ->callAction('markPickedUp', arguments: ['return' => ConsignmentReturn::sole()->id])
        ->assertDontSee('Barang retur belum diambil');
    expect(ConsignmentReturn::sole()->status)->toBe(ConsignmentReturn::STATUS_PICKED_UP);

    ($this->serve)($this->world->treasurer)
        ->call('askPayment')
        ->assertActionMounted('pay')
        ->assertSee(['Bayar Rp70.000?', 'Diambil oleh'])
        ->fillForm(['representative_name' => 'Ahmad'])
        ->callMountedAction()
        ->assertActionMounted('printSettlement')
        // Halaman di belakang jendela cetak ikut diperbarui.
        ->assertSee(['Sudah dibayar', 'Rp70.000 telah dibayarkan (Tunai) pukul 09.00.']);
    expect(ConsignmentSettlement::sole())->amount->toEqual(70000)->representative_name->toBe('Ahmad')
        ->and($this->world->consignmentDebt())->toBe(0.0)
        ->and(($this->tasks)())->toBe([]);

    ($this->serve)($this->world->clerk)
        ->assertSet("deliveries.{$product->id}", '20')
        ->assertSee('Jumlah diisi sesuai penitipan terakhir')
        ->call('saveDelivery')
        ->assertHasErrors("expiryDates.{$product->id}")
        ->assertSee('Isi tanggal kedaluwarsa Keripik Singkong.')
        ->set("expiryDates.{$product->id}", '2027-02-20')
        ->call('saveDelivery')
        ->assertActionMounted('printReceipt')
        ->assertSee(['Cetak nota titip (2 lembar)', 'Penitipan tersimpan pukul 09.00'])
        // Dikosongkan, supaya titipan yang sama tidak tercatat dua kali.
        ->assertSet("deliveries.{$product->id}", '')
        ->call('saveDelivery')
        ->assertHasErrors('delivery');
    expect($product->refresh()->stock_quantity)->toBe(20)->and(ConsignmentReceipt::count())->toBe(2);
});

it('menolak hitungan yang belum lengkap tanpa menyimpan apa pun', function () {
    $product = ($this->stockDue)();

    ($this->serve)($this->world->clerk)
        ->call('saveCount')->assertSee('Sisa Keripik Singkong belum diisi.')
        ->set("shelf.{$product->id}", 'abc')->assertHasNoErrors()
        ->call('saveCount')->assertSee('Jumlah sisa Keripik Singkong belum benar.')
        ->set("shelf.{$product->id}", '12')
        ->call('saveCount')->assertSee('Pilih penyebab Keripik Singkong berkurang.')
        ->set("causes.{$product->id}", 'expected')
        ->call('saveCount')->assertHasErrors("causes.{$product->id}");

    expect(ConsignmentCount::exists())->toBeFalse()->and($product->refresh()->stock_quantity)->toBe(15);
});

it('menerima kekurangan dengan lebih dari satu sebab', function () {
    $product = ($this->stockDue)();
    $page = ($this->serve)($this->world->clerk)
        ->set("shelf.{$product->id}", '14')->assertDontSee('Lebih dari satu penyebab')
        ->set("shelf.{$product->id}", '12')->assertSee('Lebih dari satu penyebab')
        ->set("hasSeveralCauses.{$product->id}", true)
        ->set("causeQuantities.{$product->id}.lost", '1')
        ->call('saveCount')
        ->assertHasErrors('count')
        ->assertSee('Mohon samakan jumlahnya.');

    $page->set("causeQuantities.{$product->id}.damaged", '2')->call('saveCount')->assertHasNoErrors();
    $item = ConsignmentCount::sole()->items->sole();
    expect([$item->lost_quantity, $item->damaged_quantity])->toBe([1, 2]);
});

it('membaca titik ribuan dan memperingatkan sisa yang melebihi catatan', function () {
    $product = ($this->stockDue)(1500, 1);

    ($this->serve)($this->world->clerk)
        ->set("shelf.{$product->id}", '1.499')->assertDontSee('Pilih penyebabnya')
        ->set("shelf.{$product->id}", '1.400')->assertSee('Kurang 99 bungkus. Pilih penyebabnya:')
        ->set("shelf.{$product->id}", '1.500')->assertSee('Lebih 1 bungkus dari catatan.');
});

it('meminta hitung ulang bila ada penjualan saat petugas menghitung', function () {
    $product = ($this->stockDue)();
    $page = ($this->serve)($this->world->clerk)->set("shelf.{$product->id}", '15');
    $this->world->sell([[$product, 1]]);
    ($this->open)($this->world->clerk);

    $page->call('saveCount')
        ->assertHasErrors('count')
        ->assertSee(['berubah saat Anda menghitung', 'Terjual 6, sisa menurut catatan 14'])
        ->assertSet("shelf.{$product->id}", '');
    expect(ConsignmentCount::exists())->toBeFalse();
});

it('menghitung lebih awal saat penitip mau mengambil uangnya, dan sisanya tetap dijual', function () {
    $due = ($this->stockDue)();
    $honey = $this->world->product('Madu');
    $basket = $this->world->product('Anyaman', ['category' => 'craft', 'unit' => 'buah']);
    $this->world->receive($honey, 10);
    $this->world->receive($basket, 3, null);
    $this->world->sell([[$honey, 4]]);

    ($this->serve)($this->world->clerk)
        ->assertDontSee('Terjual 4, sisa menurut catatan 6')
        ->set('early', true)
        ->assertSee(['Terjual 4, sisa menurut catatan 6', 'Akan dihitung pada Kamis, 31 Desember.'])
        ->set("shelf.{$due->id}", '15')
        ->set("shelf.{$honey->id}", '6')
        ->call('saveCount')
        ->assertHasNoErrors()
        ->assertSee('Sisa barang yang periodenya berakhir dicatat sebagai retur, sisa lainnya tetap dijual.');

    expect(ConsignmentCount::orderBy('id')->pluck('reason')->all())->toEqualCanonicalizing(['period_end', 'payout'])
        ->and($due->refresh()->stock_quantity)->toBe(0)
        ->and($honey->refresh()->stock_quantity)->toBe(6)
        ->and($basket->refresh()->stock_quantity)->toBe(3);
});

it('mengembalikan semua sisa bila penitip memintanya, dan semuanya wajib dihitung', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10);

    ($this->serve)($this->world->clerk)
        ->assertSee('Belum ada barang yang perlu dihitung.')
        ->set('early', true)->set('returnAll', true)
        ->call('saveCount')->assertHasErrors("shelf.{$product->id}")
        ->set("shelf.{$product->id}", '10')
        ->call('saveCount')->assertHasNoErrors();

    expect(ConsignmentReturn::sole()->quantity)->toBe(10)->and($product->refresh()->stock_quantity)->toBe(0);
});

it('menyebut makanan basah hari ini sebagai hitungan saat toko tutup dan boleh dilewati', function () {
    $cake = $this->world->product('Kue Lapis', ['category' => 'wet_food', 'unit' => 'buah']);
    $this->world->receive($cake, 10, '+0 days');
    expect(($this->tasks)())->toBe([['Siti Aminah', 0, 1, 0.0, 0]]);

    ($this->serve)($this->world->clerk)
        ->assertSee('Dihitung saat toko tutup.')
        ->assertSet("expiryDates.{$cake->id}", '2026-12-23')
        ->call('saveCount')->assertHasErrors('count')
        ->set("shelf.{$cake->id}", '10')
        ->call('saveCount')->assertHasNoErrors();

    $this->world->receive($cake, 5, '+0 days');
    $this->travelTo('2026-12-24 08:00:00');
    expect(($this->tasks)())->toBe([['Siti Aminah', 1, 0, 0.0, 1]]);
});

it('memasukkan titipan hari terakhir ke periode berikutnya', function () {
    $product = $this->world->product();
    $this->travelTo('2026-12-27 16:00:00');
    $this->world->receive($product, 10);
    $this->travelTo('2026-12-28 09:00:00');
    expect(($this->tasks)())->toBe([]);
    $this->travelTo('2027-01-03 09:00:00');
    expect(($this->tasks)())->toBe([['Siti Aminah', 1, 0, 0.0, 0]]);
});

it('menolak bayar sebelum dihitung dan memakai jumlah terbaru bila haknya berubah', function () {
    $product = ($this->stockDue)();
    $page = ($this->serve)($this->world->treasurer)
        ->call('askPayment')
        ->assertActionNotMounted()
        ->assertSee('Hitung sisa barang terlebih dahulu sebelum membayar.');

    $count = fn (int $expected, int $shelf, array $causes = []) => app(ConsignmentCountService::class)->record(
        $this->world->siti, ConsignmentCount::REASON_PAYOUT, [['product_id' => $product->id, 'expected' => $expected, 'shelf' => $shelf, ...$causes]], $this->world->manager,
    );
    $count(15, 15);
    $page = ($this->serve)($this->world->treasurer)->call('askPayment')->assertSee('Bayar Rp50.000?');
    $count(15, 14, ['lost' => 1]);

    $page->callMountedAction()->assertActionNotMounted()->assertHasErrors('payment')->assertSee('Rp60.000');
    expect(ConsignmentSettlement::exists())->toBeFalse();

    $page->call('askPayment')->callMountedAction()->assertActionMounted('printSettlement');
    expect((float) ConsignmentSettlement::sole()->amount)->toBe(60000.0);
});

it('mewajibkan nomor bukti untuk transfer', function () {
    $product = ($this->stockDue)();
    app(ConsignmentCountService::class)->record($this->world->siti, 'period_end', [['product_id' => $product->id, 'expected' => 15, 'shelf' => 15]], $this->world->manager);

    ($this->serve)($this->world->treasurer)
        ->assertSee('Simpanan Sukarela')
        ->assertSeeHtml('Cara pembayaran: Tunai')
        ->set('paymentMethod', ConsignmentSettlement::METHOD_BANK_TRANSFER)
        ->assertSeeHtml('Cara pembayaran: Transfer')
        ->call('askPayment')
        ->callMountedAction()->assertHasFormErrors(['reference' => 'required'])
        ->fillForm(['reference' => 'TRX-1'])
        ->callMountedAction()->assertActionMounted('printSettlement');

    expect(ConsignmentSettlement::sole())->method->toBe('bank_transfer')->reference->toBe('TRX-1');
});

it('hanya memperlihatkan langkah retur yang memang boleh', function () {
    $chips = $this->world->product();
    $cake = $this->world->product('Kue Lapis', ['category' => 'wet_food']);
    $this->world->receive($chips, 5);
    $return = fn (Product $product) => app(ConsignmentReturnService::class)->record($product, 5, ConsignmentReturn::REASON_NEAR_EXPIRY, $this->world->manager);
    $chipsReturn = $return($chips);

    ($this->serve)($this->world->clerk)
        ->assertSee(['Penitip belum diberi tahu', 'Sudah diberi tahu', 'Sudah diambil'])
        ->assertDontSee(['Keluarkan barang', 'Semua barang sudah diambil', 'Retur titipan'])
        ->callAction('markNotified', arguments: ['return' => $chipsReturn->id])
        ->assertSee('Batas ambil 6 Januari 2027');

    $this->world->receive($cake, 5, '+0 days');
    $return($cake);
    ($this->serve)($this->world->clerk)
        ->assertSee(['Batas ambil hari ini', 'Keluarkan barang'])
        ->callAction('markAllPickedUp')
        ->assertDontSee('Barang retur belum diambil');
    expect(ConsignmentReturn::where('status', '!=', ConsignmentReturn::STATUS_PICKED_UP)->exists())->toBeFalse();
});

it('mendaftarkan barang baru dan menerimanya dari halaman yang sama', function () {
    ($this->serve)($this->world->manager)
        ->assertSee(['Penitipan barang', 'Belum ada barang yang terdaftar.'])
        ->callAction('registerGoods', ['name' => 'Rempeyek', 'category' => 'craft', 'unit' => 'pack', 'expiry_alert_days' => 7, 'selling_price' => 12000, 'value' => 10000])
        ->assertHasNoActionErrors()
        ->assertSee('Rempeyek');

    $product = Product::query()->consigned()->sole();
    ($this->serve)($this->world->manager)
        ->set("deliveries.{$product->id}", '7')
        ->call('saveDelivery')
        ->assertActionMounted('printReceipt');
    expect($product->refresh()->stock_quantity)->toBe(7);

    ($this->serve)($this->world->clerk)->assertDontSee('Daftarkan barang baru');
});

it('menahan titipan dari penitip nonaktif', function () {
    $product = $this->world->product();
    $this->world->siti->update(['is_active' => false]);

    ($this->serve)($this->world->clerk)
        ->assertSee('Penitip ini nonaktif')
        ->set("deliveries.{$product->id}", '5')->set("expiryDates.{$product->id}", '2027-02-20')
        ->call('saveDelivery')->assertHasErrors('delivery');
    expect(ConsignmentReceipt::exists())->toBeFalse();
});

it('menolak langkah di luar izin walau dipanggil langsung', function () {
    $product = ($this->stockDue)();

    ($this->serve)($this->world->treasurer)
        ->assertSee(['Penghitungan dilakukan oleh petugas toko.', 'Penerimaan barang dilakukan oleh petugas toko.'])
        ->set("shelf.{$product->id}", '15')->call('saveCount')->assertHasErrors('count')
        ->set("deliveries.{$product->id}", '5')->set("expiryDates.{$product->id}", '2027-02-20')->call('saveDelivery')->assertHasErrors('delivery');
    ($this->serve)($this->world->clerk)->assertActionHidden('pay');

    expect(ConsignmentCount::exists())->toBeFalse()->and(ConsignmentReceipt::count())->toBe(1);
});

it('tidak membuka penitip koperasi lain', function () {
    $other = $this->world->cooperative->replicate()->forceFill(['name' => 'Lain', 'slug' => 'lain']);
    $other->save();
    $stranger = $this->world->supplier('Orang Lain');
    $stranger->forceFill(['cooperative_id' => $other->id])->save();
    ($this->open)($this->world->clerk);

    $this->get(route('filament.admin.konsinyasi.resources.penitip.serve', ['tenant' => $this->world->cooperative, 'record' => $stranger->id]))->assertNotFound();
});

it('menampilkan tugas hari ini di daftar penitip dan menu yang ringkas', function () {
    ($this->stockDue)();
    ($this->open)($this->world->manager);

    Livewire::test(ListSuppliers::class)
        ->assertSee(['Perlu dikerjakan hari ini', 'Hitung sisa 1 barang', 'Semua penitip', 'Tambah penitip'])
        ->assertCanSeeTableRecords([$this->world->siti])
        ->assertSeeInOrder(['Penitip', 'Riwayat', 'Laporan']);
});

it('menampilkan penitipan barang sebagai langkah pertama', function () {
    ($this->serve)($this->world->manager)
        ->assertSeeInOrder(['Penitipan barang', 'Hitung sisa barang', 'Pembayaran']);
});

it('menutup pesan berhasil sampai ada simpanan berikutnya', function () {
    $basket = $this->world->product('Anyaman', ['category' => 'craft', 'unit' => 'pcs']);
    $save = fn () => ($this->serve)($this->world->clerk)->set("deliveries.{$basket->id}", '5')->call('saveDelivery');

    $save()->assertSee('Penitipan tersimpan pukul')
        ->unmountAction()
        ->call('dismissMessage', 'delivery', ConsignmentReceipt::query()->latest('id')->value('id'))
        ->assertDontSee('Penitipan tersimpan pukul')
        ->assertSee('Cetak nota');

    // Tetap tertutup setelah halaman dimuat ulang.
    ($this->serve)($this->world->clerk)->assertDontSee('Penitipan tersimpan pukul');

    $save()->assertSee('Penitipan tersimpan pukul');
});

it('mencatat barang retur sudah diambil saat dibayar, lalu statusnya hilang setelah pesan ditutup', function () {
    $product = ($this->stockDue)();
    ($this->serve)($this->world->clerk)->set("shelf.{$product->id}", '15')->call('saveCount')->assertHasNoErrors();
    expect(ConsignmentReturn::sole()->status)->toBe(ConsignmentReturn::STATUS_WAITING);

    $page = ($this->serve)($this->world->treasurer)
        ->call('askPayment')
        ->assertSee('Barang retur ikut dicatat sudah diambil.')
        ->callMountedAction()
        ->assertSee('Sudah dibayar')
        ->assertDontSee('Barang retur belum diambil');
    expect(ConsignmentReturn::sole())->status->toBe(ConsignmentReturn::STATUS_PICKED_UP)->resolved_by->toBe($this->world->treasurer->id);

    $page->unmountAction()
        ->call('dismissMessage', 'payment', ConsignmentSettlement::sole()->id)
        ->assertDontSee(['Sudah dibayar', 'telah dibayarkan'])
        ->assertSee(['Tidak ada yang perlu dibayar.', 'Cetak bukti bayar']);
});

it('mendahulukan barang yang terakhir dititipkan dan membuka daftar bila isian yang salah tersembunyi', function () {
    $goods = collect(['Anyaman', 'Bakul', 'Caping', 'Dompet', 'Ember'])
        ->mapWithKeys(fn (string $name): array => [$name => $this->world->product($name, ['category' => 'craft', 'unit' => 'pcs'])]);
    ($this->serve)($this->world->clerk)
        ->assertSee('Tampilkan 2 barang lainnya')
        ->assertSeeInOrder(['Anyaman', 'Bakul', 'Caping', 'Dompet', 'Ember'])
        ->set("deliveries.{$goods['Ember']->id}", 'x')
        ->call('saveDelivery')
        ->assertHasErrors("deliveries.{$goods['Ember']->id}")
        ->assertSet('showsAllGoods', true)
        ->set("deliveries.{$goods['Ember']->id}", '4')
        ->call('saveDelivery')
        ->assertHasNoErrors()
        ->assertSet('showsAllGoods', false)
        ->assertSeeInOrder(['Ember', 'Anyaman', 'Bakul', 'Caping', 'Dompet']);
    expect($goods['Ember']->refresh()->stock_quantity)->toBe(4);
});

it('tidak menampilkan tombol barang lainnya bila barangnya tiga', function () {
    foreach (['Anyaman', 'Bakul', 'Caping'] as $name) {
        $this->world->product($name, ['category' => 'craft', 'unit' => 'pcs']);
    }

    ($this->serve)($this->world->clerk)->assertSee('Caping')->assertDontSee('barang lainnya');
});
