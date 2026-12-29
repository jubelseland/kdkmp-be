<?php

declare(strict_types=1);

use App\Filament\Clusters\Konsinyasi\KonsinyasiCluster;
use App\Filament\Pages\Consignment\ConsignmentReport;
use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use App\Filament\Resources\Consignments\Counts\Pages\ListConsignmentCounts;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use App\Filament\Resources\Consignments\Receipts\Pages\ListConsignmentReceipts;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use App\Filament\Resources\Consignments\Returns\Pages\ListConsignmentReturns;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\Consignments\Settlements\Pages\ListConsignmentSettlements;
use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReturn;
use App\Models\ConsignmentSettlement;
use App\Models\Product;
use App\Models\User;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentReturnService;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Support\Shield\ShieldPermissionUi;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $this->undoFake = Repeater::fake();
    $this->open = function (User $user): void {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->world->cooperative->refresh(), isQuiet: true);
    };
    $this->countAll = fn (Product $product, int $expected, int $shelf, array $causes = [], string $reason = ConsignmentCount::REASON_PAYOUT): ConsignmentCount => app(ConsignmentCountService::class)->record(
        $this->world->siti,
        $reason,
        [['product_id' => $product->id, 'expected' => $expected, 'shelf' => $shelf, ...$causes]],
        $this->world->manager,
    );
});

afterEach(fn () => ($this->undoFake)());

it('menampilkan menu Konsinyasi dan Barang Titipan untuk Ketua', function () {
    $product = $this->world->product();
    ($this->open)($this->world->user('Ketua'));

    expect(KonsinyasiCluster::canAccessClusteredComponents())->toBeTrue()
        ->and(ConsignmentReceiptResource::canAccess())->toBeTrue()
        ->and(SupplierResource::canAccess())->toBeTrue()
        ->and(ConsignmentReport::canAccess())->toBeTrue()
        ->and(ConsignmentSettlementResource::canCreate())->toBeFalse();

    Livewire::withQueryParams(['jenis' => 'titipan'])->test(ListProducts::class)
        ->assertCanSeeTableRecords([$product])
        ->assertActionVisible('create')
        ->assertActionVisible(TestAction::make('edit')->table($product))
        ->assertActionVisible(TestAction::make('toggleActive')->table($product))
        ->assertActionHidden('import_products');
});

it('membuka layar sesuai peran masing-masing', function () {
    $pages = [
        'barang' => ProductResource::class,
        'masuk' => ConsignmentReceiptResource::class,
        'hitung' => ConsignmentCountResource::class,
        'retur' => ConsignmentReturnResource::class,
        'bayar' => ConsignmentSettlementResource::class,
        'laporan' => ConsignmentReport::class,
        'supplier' => SupplierResource::class,
    ];
    $visible = function (User $user) use ($pages): array {
        ($this->open)($user);

        return array_keys(array_filter($pages, fn (string $page): bool => $page::canAccess()));
    };

    expect($visible($this->world->clerk))->toBe(['barang', 'masuk', 'hitung', 'retur', 'supplier'])
        ->and($visible($this->world->treasurer))->toBe(['barang', 'masuk', 'hitung', 'retur', 'bayar', 'laporan', 'supplier'])
        ->and($visible($this->world->manager))->toBe(['barang', 'masuk', 'hitung', 'retur', 'bayar', 'laporan', 'supplier']);
});

it('menyembunyikan seluruh menu bila fiturnya belum dinyalakan', function () {
    $this->world->cooperative->forceFill(['consignment_enabled' => false])->save();
    ($this->open)($this->world->manager);

    expect(KonsinyasiCluster::canAccessClusteredComponents())->toBeFalse()
        ->and(collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map->getLabel()->all())->not->toContain('Konsinyasi')
        ->and(ProductResource::canAccess())->toBeFalse()
        ->and(ConsignmentReceiptResource::canAccess())->toBeFalse();
});

it('tidak menggeser menu Produk sebagai resource utama barang', function () {
    expect(Filament::getPanel('admin')->getModelResource(Product::class))->toBe(ProductResource::class);
});

it('mendaftarkan barang titipan dari formulir Produk dengan satu isian bagi hasil', function () {
    ($this->open)($this->world->manager);

    Livewire::withQueryParams(['jenis' => 'titipan'])->test(CreateProduct::class)
        ->assertSchemaStateSet(['kind' => 'titipan'])
        ->fillForm(['titipan' => [
            'supplier_id' => $this->world->siti->id,
            'name' => 'Kue Lapis',
            'category' => 'wet_food',
            'unit' => 'buah',
            'expiry_alert_days' => 0,
            'selling_price' => 5000,
            'value' => 4500,
            'member_selling_price' => 4800,
            'tiers' => [['min_quantity' => 10, 'price' => 4600]],
            'extra_units' => [['label' => 'Dus isi 12', 'conversion_factor' => 12, 'selling_price' => 55000]],
        ]])
        ->assertSchemaStateSet(['titipan.cooperative_share' => 500])
        ->assertSee('10% dari harga jual.')
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProductResource::getUrl('index', ['jenis' => 'titipan']));

    $product = Product::query()->consigned()->sole();

    expect($product->name)->toBe('Kue Lapis')
        ->and($product->supplier_id)->toBe($this->world->siti->id)
        ->and($product->barcode)->not->toBeEmpty()
        ->and($product->consignmentTerm->describe())->toBe('Bagian penitip Rp4.500')
        ->and($product->units()->pluck('label')->all())->toBe(['Buah', 'Dus isi 12'])
        ->and($product->units()->first()->tiers()->first()->price)->toEqual(4600);
});

it('tetap di barang titipan setelah menekan Buat & buat lainnya', function () {
    $this->world->grant($this->world->manager, 'ViewAny:Product', 'Create:Product');
    ($this->open)($this->world->manager);

    Livewire::test(CreateProduct::class)
        ->assertSchemaStateSet(['kind' => 'toko'])
        ->fillForm(['kind' => 'titipan'])
        ->fillForm(['titipan' => [
            'supplier_id' => $this->world->siti->id, 'name' => 'Kue Lapis', 'category' => 'wet_food', 'unit' => 'buah',
            'expiry_alert_days' => 0, 'selling_price' => 5000, 'value' => 4500,
        ]])
        ->call('createAnother')
        ->assertHasNoFormErrors()
        ->assertSchemaStateSet(['kind' => 'titipan', 'titipan.name' => null]);

    expect(Product::query()->consigned()->count())->toBe(1);
});

it('menampilkan alasan penolakan dan tidak menyimpan bila harganya di bawah bagian penitip', function () {
    ($this->open)($this->world->manager);

    Livewire::withQueryParams(['jenis' => 'titipan'])->test(CreateProduct::class)
        ->fillForm(['titipan' => [
            'supplier_id' => $this->world->siti->id,
            'name' => 'Keripik',
            'category' => 'craft',
            'unit' => 'bungkus',
            'expiry_alert_days' => 7,
            'selling_price' => 9000,
            'value' => 10000,
        ]])
        ->assertSee('lebih besar dari harga jual. Periksa lagi')
        ->call('create')
        ->assertNotified('Barang belum disimpan')
        ->assertNoRedirect();

    expect(Product::query()->consigned()->exists())->toBeFalse();
});

it('tetap menyimpan barang toko dari formulir yang sama', function () {
    $this->world->grant($this->world->manager, 'ViewAny:Product', 'Create:Product', 'Update:Product');
    ($this->open)($this->world->manager);
    ProductResource::observeTenancyModelCreation(Filament::getPanel('admin'));

    Livewire::test(CreateProduct::class)
        ->assertSchemaStateSet(['kind' => 'toko'])
        ->fillForm(['type' => 'grocery'])
        ->fillForm(['store_id' => $this->world->store->id, 'name' => 'Gula 1 kg', 'unit' => 'pcs', 'selling_price' => 18000])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProductResource::getUrl('index'));

    $product = Product::query()->sole();
    expect($product->is_consignment)->toBeFalse()
        ->and($product->supplier_id)->toBeNull()
        ->and($product->units()->sole()->label)->toBe('Pcs');

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet(['kind' => 'toko', 'name' => 'Gula 1 kg'])
        ->fillForm(['name' => 'Gula Pasir 1 kg'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($product->refresh()->name)->toBe('Gula Pasir 1 kg');
});

it('tidak mengizinkan barang toko dibuat oleh pengurus yang hanya berhak atas titipan', function () {
    ($this->open)($this->world->manager);

    expect(array_keys(ProductResource::kindOptions()))->toBe(['titipan']);

    Livewire::test(CreateProduct::class)
        ->set('data.kind', 'toko')
        ->fillForm(['name' => 'Selundupan', 'type' => 'grocery', 'store_id' => $this->world->store->id, 'unit' => 'pcs', 'selling_price' => 1000])
        ->call('create');

    expect(Product::query()->exists())->toBeFalse();
});

it('mengubah harga dan keterangan barang titipan tanpa menghapus isian yang tidak tampil', function () {
    $product = $this->world->product(data: ['description' => 'Rasa asin'], prices: [
        'extra_units' => [['label' => 'Dus isi 12', 'conversion_factor' => 12, 'selling_price' => 140000]],
    ]);
    $unitIds = $product->units()->pluck('id')->all();
    ($this->open)($this->world->manager);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet(['kind' => 'titipan', 'titipan.name' => 'Keripik Singkong', 'titipan.value' => 10000])
        ->assertActionHidden('delete')
        ->fillForm(['titipan' => ['name' => 'Keripik Asin', 'category' => 'craft', 'selling_price' => 13000]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProductResource::getUrl('index', ['jenis' => 'titipan']));

    expect($product->refresh()->only(['name', 'description', 'food_permit_number']))->toBe([
        'name' => 'Keripik Asin', 'description' => 'Rasa asin', 'food_permit_number' => 'P-IRT 1234',
    ])->and((float) $product->selling_price)->toBe(13000.0)
        // Nomor satuan tidak berubah: perangkat kasir yang sedang offline masih memakainya.
        ->and($product->units()->pluck('id')->all())->toBe($unitIds);

    Livewire::withQueryParams(['jenis' => 'titipan'])->test(ListProducts::class)
        ->mountAction(TestAction::make('priceHistory')->table($product))
        ->assertMountedActionModalSee(['Rp13.000', 'Rp12.000', 'Bagian penitip Rp10.000']);
});

it('menampilkan kesepakatan komisi lama sebagai bagian penitip yang senilai', function () {
    $product = $this->world->product(prices: ['scheme' => 'percent', 'value' => 10, 'selling_price' => 12000]);
    ($this->open)($this->world->manager);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet(['titipan.value' => 10800])
        ->assertSchemaStateSet(['titipan.cooperative_share' => 1200])
        ->assertSee('10% dari harga jual.');
});

it('mempertahankan komisi lama selama harga jual dan bagian penitip tidak diubah', function () {
    $product = $this->world->product(prices: ['scheme' => 'percent', 'value' => 10, 'selling_price' => 12000, 'extra_units' => [
        ['label' => 'Dus isi 12', 'conversion_factor' => 12, 'selling_price' => 125000],
    ]]);
    ($this->open)($this->world->manager);
    $edit = fn (array $data) => Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['titipan' => $data])->call('save')->assertHasNoFormErrors()->assertRedirect();

    $edit(['name' => 'Keripik Asin']);
    expect($product->refresh()->name)->toBe('Keripik Asin')
        ->and($product->consignmentTerms()->count())->toBe(1)
        ->and($product->consignmentTerm->describe())->toBe('Komisi 10%');

    $edit(['value' => 10000]);
    expect($product->fresh()->consignmentTerm->describe())->toBe('Bagian penitip Rp10.000');
});

it('memisahkan barang toko dan barang titipan di menu Produk', function () {
    $consigned = $this->world->product();
    $own = $this->world->ownProduct();
    $this->world->grant($this->world->manager, 'ViewAny:Product');
    ($this->open)($this->world->manager);

    Livewire::test(ListProducts::class)
        ->assertSee(['Barang Toko', 'Barang Titipan'])
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$consigned])
        ->assertActionVisible('exportExcel');

    Livewire::withQueryParams(['jenis' => 'titipan'])->test(ListProducts::class)
        ->assertCanSeeTableRecords([$consigned])
        ->assertCanNotSeeTableRecords([$own])
        ->assertActionHidden('exportExcel')
        ->assertActionHidden('import_products')
        ->searchTable('Siti')
        ->assertCanSeeTableRecords([$consigned]);
});

it('membuka barang titipan untuk sekretaris tanpa barang toko dan tanpa pengaturan harga', function () {
    $product = $this->world->product();
    $own = $this->world->ownProduct();
    ($this->open)($this->world->clerk);

    Livewire::withQueryParams(['jenis' => 'toko'])->test(ListProducts::class)
        ->assertCanSeeTableRecords([$product])
        ->assertCanNotSeeTableRecords([$own])
        ->assertDontSee('Barang Toko')
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make('edit')->table($product))
        ->assertActionHidden(TestAction::make('toggleActive')->table($product));

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->assertForbidden();
});

it('menerima titipan lalu langsung membuka cetak nota dan label', function () {
    $product = $this->world->product();
    ($this->open)($this->world->clerk);

    Livewire::test(ListConsignmentReceipts::class)
        ->callAction('receiveGoods', [
            'supplier_id' => $this->world->siti->id,
            'items' => [['product_id' => $product->id, 'quantity' => '20', 'expires_on' => today()->addDays(30)->toDateString()]],
        ])
        ->assertActionMounted('printReceipt')
        // Halaman dirender penuh supaya tabel di belakang jendela cetak langsung memuat nota barunya.
        ->assertSee('Cetak nota titip (2 lembar)')
        ->assertCanSeeTableRecords(ConsignmentReceipt::all());

    expect($product->refresh()->stock_quantity)->toBe(20);
});

it('membatalkan nota titip yang salah catat', function () {
    $product = $this->world->product();
    $receipt = $this->world->receive($product, 20);
    ($this->open)($this->world->clerk);

    Livewire::test(ListConsignmentReceipts::class)
        ->callAction(TestAction::make('cancelReceipt')->table($receipt), ['reason' => 'Salah jumlah'])
        ->assertHasNoActionErrors();

    expect($receipt->refresh()->isCancelled())->toBeTrue()->and($product->refresh()->stock_quantity)->toBe(0);
});

it('menyiapkan baris hitung dari catatan dan menyimpan hasil beserta sebabnya', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->open)($this->world->clerk);

    $page = Livewire::test(ListConsignmentCounts::class)
        ->mountAction('countGoods')
        ->fillForm(['supplier_id' => $this->world->siti->id])
        ->assertMountedActionModalSee('catatan: 15 bungkus');
    $row = array_key_first($page->get('mountedActions.0.data.items'));
    $page->set("mountedActions.0.data.items.{$row}.shelf", '13')
        ->set("mountedActions.0.data.items.{$row}.lost", '2')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Hitungan disimpan');

    $item = ConsignmentCount::query()->sole()->items()->sole();

    expect([$item->shelf_quantity, $item->lost_quantity, $item->sold_quantity])->toBe([13, 2, 5])
        ->and((float) $item->compensation_amount)->toBe(20000.0)
        ->and($product->refresh()->stock_quantity)->toBe(0);
});

it('mencatat retur, memberi tahu, dan menandai sudah diambil', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10);
    ($this->open)($this->world->clerk);

    $page = Livewire::test(ListConsignmentReturns::class)
        ->callAction('returnConsignment', ['product_id' => $product->id, 'reason' => 'near_expiry', 'quantity' => '4'])
        ->assertHasNoActionErrors();
    $return = ConsignmentReturn::query()->sole();

    $page->assertActionHidden(TestAction::make('discard')->table($return))
        ->callAction(TestAction::make('markNotified')->table($return));
    expect($return->refresh()->pickup_deadline->toDateString())->toBe(today()->addDays(14)->toDateString());

    $page->callAction(TestAction::make('markPickedUpDirect')->table($return->refresh()));
    expect($return->refresh()->status)->toBe(ConsignmentReturn::STATUS_PICKED_UP);
});

it('meminta kepastian toko sudah tutup sebelum mengeluarkan makanan basah', function () {
    $product = $this->world->product('Kue Lapis', ['category' => 'wet_food']);
    $this->world->receive($product, 10, '+0 days');
    $return = app(ConsignmentReturnService::class)->record($product, 10, ConsignmentReturn::REASON_NEAR_EXPIRY, $this->world->manager);
    ($this->open)($this->world->manager);

    Livewire::test(ListConsignmentReturns::class)
        ->callAction(TestAction::make('discard')->table($return), ['store_closed' => false])
        ->assertHasActionErrors(['store_closed']);
    expect($return->refresh()->isWaiting())->toBeTrue();

    Livewire::test(ListConsignmentReturns::class)
        ->callAction(TestAction::make('discard')->table($return), ['store_closed' => true])
        ->assertHasNoActionErrors();
    expect($return->refresh()->status)->toBe(ConsignmentReturn::STATUS_DISCARDED);
});

it('membayar seluruh hak yang sudah dihitung lalu membuka cetak bukti', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 15);
    ($this->open)($this->world->treasurer);

    Livewire::test(ListConsignmentSettlements::class)
        ->mountAction('payConsignor')
        ->fillForm(['supplier_id' => $this->world->siti->id])
        ->assertMountedActionModalSee('Rp50.000')
        ->fillForm(['method' => 'cash', 'representative_name' => 'Ahmad'])
        ->callMountedAction()
        ->assertActionMounted('printSettlement');

    expect(ConsignmentSettlement::query()->sole())
        ->amount->toEqual(50000)
        ->representative_name->toBe('Ahmad');
});

it('membatalkan pembayaran penitip hanya oleh bendahara', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 15);
    $settlement = app(ConsignmentSettlementService::class)->pay($this->world->siti, 'cash', 50000, $this->world->treasurer);

    ($this->open)($this->world->manager);
    Livewire::test(ListConsignmentSettlements::class)
        ->assertActionHidden('payConsignor')
        ->assertActionHidden(TestAction::make('cancelSettlement')->table($settlement));

    ($this->open)($this->world->treasurer);
    Livewire::test(ListConsignmentSettlements::class)
        ->callAction(TestAction::make('cancelSettlement')->table($settlement), ['reason' => 'Salah orang'])
        ->assertHasNoActionErrors();
    expect($settlement->refresh()->isCancelled())->toBeTrue();
});

it('menampilkan laporan per penitip, kedaluwarsa, kecocokan, dan kehilangan', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20, '+3 days');
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 12, ['lost' => 2, 'damaged' => 1]);
    ($this->open)($this->world->treasurer);

    Livewire::test(ConsignmentReport::class)
        ->assertCanSeeTableRecords([$this->world->siti])
        ->assertTableColumnStateSet('payable_amount', 70000, $this->world->siti)
        ->assertSee('3 hari lagi')
        ->assertSee('Cocok.')
        ->assertSee('Keripik Singkong 12 bungkus')
        ->call('showReport', 'losses')
        ->assertCanSeeTableRecords([$product])
        ->assertTableColumnStateSet('lost_total', 2, $product)
        ->assertTableColumnStateSet('damaged_total', 1, $product)
        ->assertTableColumnStateSet('cost_total', 20000, $product)
        ->filterTable('period', ['from' => today()->subMonth()->toDateString(), 'until' => today()->subDay()->toDateString()])
        ->assertCanNotSeeTableRecords([$product]);
});

it('mencetak nota, bukti, dan label dengan lebar kertas 58 mm', function () {
    $product = $this->world->product('Keripik Singkong Balado Pedas Manis Kemasan Besar Bu Siti');
    $receipt = $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 15);
    $settlement = app(ConsignmentSettlementService::class)->pay($this->world->siti, 'cash', 50000, $this->world->treasurer);
    $builder = app(ConsignmentDocumentBuilder::class);
    $note = $builder->receipt($receipt->fresh());
    $proof = $builder->settlement($settlement->fresh());

    foreach ([...$note['lines'], ...$proof['lines']] as $line) {
        expect(mb_strlen($line))->toBeLessThanOrEqual(32);
    }

    expect($note['copies'])->toBe(2)
        ->and(implode("\n", $note['lines']))->toContain('20 bungkus')->toContain('14 hari')->toContain($receipt->items->first()->expires_on->format('d/m/Y'))
        ->and(implode("\n", $proof['lines']))->toContain('Terjual 5 bungkus')->toContain('50.000')->toContain('Tunai')
        ->and($builder->labels($receipt->fresh()))->toBe([[
            'name' => 'Keripik Singkong Balado Pedas Ma', 'price' => 'Rp12.000', 'code' => $product->barcode, 'copies' => 20,
        ]]);
});

it('menyalakan dan mematikan fitur dari halaman koperasi hanya oleh superadmin', function () {
    $this->world->cooperative->forceFill(['consignment_enabled' => false])->save();
    ($this->open)(User::factory()->ops()->create());
    $page = fn () => Livewire::test(ViewCooperative::class, ['record' => $this->world->cooperative->getRouteKey()]);

    Gate::before(fn () => true);
    $page()->callAction('toggleConsignment')->assertNotified('Konsinyasi menyala');
    expect($this->world->cooperative->refresh()->consignment_enabled)->toBeTrue();

    $this->world->receive($this->world->product(), 5);
    $page()->callAction('toggleConsignment')->assertNotified('Konsinyasi belum diubah');
    expect($this->world->cooperative->refresh()->consignment_enabled)->toBeTrue();

    ($this->open)($this->world->manager);
    $page()->assertActionHidden('toggleConsignment');
});

it('menampilkan izin titipan di pengaturan peran', function () {
    expect(array_keys(ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_STORE]))
        ->toContain('Receive:Consignment', 'Settle:Consignment', 'ViewReport:Consignment')
        ->and(ShieldPermissionUi::opsCustomPermissionOptions())->not->toHaveKey('Receive:Consignment')
        ->and(ShieldPermissionUi::consignmentPermissionOptions())->toHaveCount(6)->toHaveKey('Settle:Consignment', 'Bayar penitip');
});

it('membolehkan bendahara membayar jumlah terbaru setelah haknya berubah saat formulir terbuka', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 15);
    ($this->open)($this->world->treasurer);
    $page = Livewire::test(ListConsignmentSettlements::class)
        ->mountAction('payConsignor')
        ->fillForm(['supplier_id' => $this->world->siti->id, 'method' => 'cash']);

    ($this->countAll)($product, 15, 14, ['lost' => 1]);

    $page->callMountedAction()->assertNotified('Pembayaran belum dicatat')->assertActionMounted('payConsignor')->assertMountedActionModalSee('Rp60.000');
    expect(ConsignmentSettlement::query()->exists())->toBeFalse();

    $page->callMountedAction()->assertActionMounted('printSettlement');
    expect((float) ConsignmentSettlement::query()->sole()->amount)->toBe(60000.0);
});

it('menampilkan isian sebab dengan benar saat jumlah di rak diketik dengan titik ribuan', function () {
    $product = $this->world->product();
    $this->world->receive($product, 1500);
    ($this->open)($this->world->manager);

    $page = Livewire::test(ListConsignmentCounts::class)
        ->mountAction('countGoods')
        ->fillForm(['supplier_id' => $this->world->siti->id, 'reason' => ConsignmentCount::REASON_PAYOUT]);
    $shelf = 'mountedActions.0.data.items.'.array_key_first($page->get('mountedActions.0.data.items')).'.shelf';

    $page->set($shelf, '1.500')->assertMountedActionModalDontSee('Rusak wajar')
        ->set($shelf, '1.400')->assertMountedActionModalSee('Rusak wajar');
});

it('menampilkan pilihan bawa pulang hanya bila ada barang yang dikembalikan', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10);
    ($this->open)($this->world->manager);
    $toggle = 'Penitip langsung membawa pulang';

    $page = Livewire::test(ListConsignmentCounts::class)
        ->mountAction('countGoods')
        ->fillForm(['supplier_id' => $this->world->siti->id, 'reason' => ConsignmentCount::REASON_PAYOUT]);
    $row = 'mountedActions.0.data.items.'.array_key_first($page->get('mountedActions.0.data.items'));

    $page->set("{$row}.shelf", '10')->assertMountedActionModalDontSee($toggle)
        ->set("{$row}.returned", '0')->assertMountedActionModalDontSee($toggle)
        ->set("{$row}.returned", '3')->assertMountedActionModalSee($toggle)
        ->set('mountedActions.0.data.reason', ConsignmentCount::REASON_PERIOD_END)->assertMountedActionModalSee($toggle)
        ->set("{$row}.shelf", '0')->assertMountedActionModalDontSee($toggle)
        ->set("{$row}.shelf", '10')
        ->set('mountedActions.0.data.returns_picked_up', true)
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Hitungan disimpan');

    $return = ConsignmentReturn::query()->sole();
    expect([$return->quantity, $return->status])->toBe([10, ConsignmentReturn::STATUS_PICKED_UP]);
});

it('tidak menampilkan kesalahan database mentah ke pengguna', function () {
    expect(fn () => ConsignmentScreen::attempt('Titipan belum disimpan', fn () => DB::select('select * from tabel_rahasia')))->toThrow(Halt::class);

    Notification::assertNotified(Notification::make()
        ->title('Titipan belum disimpan')
        ->body('Ada gangguan di aplikasi. Coba lagi; bila tetap gagal, hubungi admin.')
        ->danger());
});

it('menghitung angka ketiga dari dua isian harga jual, bagian penitip, dan bagian koperasi', function (array $filled, array $result) {
    ($this->open)($this->world->user('Ketua'));

    $page = Livewire::withQueryParams(['jenis' => 'titipan'])->test(CreateProduct::class);

    foreach ($filled as $field => $value) {
        $page->set("data.titipan.{$field}", $value);
    }

    $page->assertSchemaStateSet(collect($result)->mapWithKeys(fn ($value, string $field): array => ["titipan.{$field}" => $value])->all());
})->with([
    'harga jual dan bagian penitip' => [['selling_price' => 20000, 'value' => 15000], ['cooperative_share' => 5000]],
    'harga jual dan bagian koperasi' => [['selling_price' => 20000, 'cooperative_share' => 4000], ['value' => 16000]],
    'bagian penitip dan bagian koperasi' => [['value' => 8000, 'cooperative_share' => 2000], ['selling_price' => 10000]],
    'bagian koperasi dan bagian penitip' => [['cooperative_share' => 2000, 'value' => 8000], ['selling_price' => 10000]],
]);

it('menghitung ulang bagian koperasi saat harga jual diganti dan menampilkannya saat diubah', function () {
    $product = $this->world->product();
    ($this->open)($this->world->user('Ketua'));

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet(['titipan.value' => 10000, 'titipan.cooperative_share' => 2000])
        ->set('data.titipan.selling_price', 13000)
        ->assertSchemaStateSet(['titipan.cooperative_share' => 3000, 'titipan.value' => 10000])
        ->set('data.titipan.cooperative_share', 1000)
        ->assertSchemaStateSet(['titipan.value' => 12000]);
});
