<?php

declare(strict_types=1);

use App\Filament\Clusters\TitipanAnggota\TitipanAnggotaCluster;
use App\Filament\Pages\Consignment\ConsignedProducts;
use App\Filament\Pages\Consignment\ConsignmentReport;
use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use App\Filament\Resources\Consignments\Counts\Pages\ListConsignmentCounts;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use App\Filament\Resources\Consignments\Receipts\Pages\ListConsignmentReceipts;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use App\Filament\Resources\Consignments\Returns\Pages\ListConsignmentReturns;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\Consignments\Settlements\Pages\ListConsignmentSettlements;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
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

it('membuka layar sesuai peran masing-masing', function () {
    $pages = [
        'barang' => ConsignedProducts::class,
        'masuk' => ConsignmentReceiptResource::class,
        'hitung' => ConsignmentCountResource::class,
        'retur' => ConsignmentReturnResource::class,
        'bayar' => ConsignmentSettlementResource::class,
        'laporan' => ConsignmentReport::class,
    ];
    $visible = function (User $user) use ($pages): array {
        ($this->open)($user);

        return array_keys(array_filter($pages, fn (string $page): bool => $page::canAccess()));
    };

    expect($visible($this->world->clerk))->toBe(['barang', 'masuk', 'hitung', 'retur'])
        ->and($visible($this->world->treasurer))->toBe(['barang', 'masuk', 'hitung', 'retur', 'bayar', 'laporan'])
        ->and($visible($this->world->manager))->toBe(['barang', 'masuk', 'hitung', 'retur', 'bayar', 'laporan']);
});

it('menyembunyikan seluruh menu bila fiturnya belum dinyalakan', function () {
    $this->world->cooperative->forceFill(['consignment_enabled' => false])->save();
    ($this->open)($this->world->manager);

    expect(TitipanAnggotaCluster::canAccessClusteredComponents())->toBeFalse()
        ->and(collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map->getLabel()->all())->not->toContain('Titipan Anggota')
        ->and(ConsignedProducts::canAccess())->toBeFalse()
        ->and(ConsignmentReceiptResource::canAccess())->toBeFalse();
});

it('tidak menggeser menu Produk sebagai resource utama barang', function () {
    expect(Filament::getPanel('admin')->getModelResource(Product::class))->toBe(ProductResource::class);
});

it('mendaftarkan barang baru lengkap dengan harga bertingkat dari layar Barang Titipan', function () {
    ($this->open)($this->world->manager);

    Livewire::test(ConsignedProducts::class)
        ->callAction('registerProduct', [
            'member_id' => $this->world->siti->id,
            'name' => 'Kue Lapis',
            'category' => 'wet_food',
            'unit' => 'buah',
            'expiry_alert_days' => 0,
            'scheme' => 'percent',
            'value' => 10,
            'selling_price' => 5000,
            'tiers' => [['min_quantity' => 10, 'price' => 4600]],
        ])
        ->assertHasNoActionErrors();

    $product = Product::query()->consigned()->sole();

    expect($product->name)->toBe('Kue Lapis')
        ->and($product->barcode)->not->toBeEmpty()
        ->and($product->consignmentTerm->describe())->toBe('Komisi 10%')
        ->and($product->units()->first()->tiers()->first()->price)->toEqual(4600);
});

it('menampilkan alasan penolakan dan menahan formulir bila harganya di bawah hak penitip', function () {
    ($this->open)($this->world->manager);

    Livewire::test(ConsignedProducts::class)
        ->callAction('registerProduct', [
            'member_id' => $this->world->siti->id,
            'name' => 'Keripik',
            'category' => 'craft',
            'unit' => 'bungkus',
            'expiry_alert_days' => 7,
            'scheme' => 'margin',
            'value' => 10000,
            'selling_price' => 9000,
        ])
        ->assertNotified('Barang belum disimpan')
        ->assertActionMounted('registerProduct');

    expect(Product::query()->consigned()->exists())->toBeFalse();
});

it('mengubah harga dan keterangan barang tanpa menghapus isian yang tidak tampil', function () {
    $product = $this->world->product(data: ['description' => 'Rasa asin']);
    ($this->open)($this->world->manager);

    Livewire::test(ConsignedProducts::class)
        ->callAction(TestAction::make('changePrices')->table($product), ['selling_price' => 13000])
        ->assertHasNoActionErrors()
        ->callAction(TestAction::make('updateDetails')->table($product), ['name' => 'Keripik Asin', 'category' => 'craft'])
        ->assertHasNoActionErrors()
        ->mountAction(TestAction::make('priceHistory')->table($product))
        ->assertMountedActionModalSee(['Rp13.000', 'Rp12.000']);

    expect($product->refresh()->only(['name', 'description', 'food_permit_number']))->toBe([
        'name' => 'Keripik Asin', 'description' => 'Rasa asin', 'food_permit_number' => 'P-IRT 1234',
    ])->and((float) $product->selling_price)->toBe(13000.0);
});

it('menyembunyikan pengaturan harga dari sekretaris', function () {
    $product = $this->world->product();
    ($this->open)($this->world->clerk);

    Livewire::test(ConsignedProducts::class)
        ->assertCanSeeTableRecords([$product])
        ->assertActionHidden('registerProduct')
        ->assertActionHidden(TestAction::make('changePrices')->table($product))
        ->assertActionHidden(TestAction::make('toggleActive')->table($product));
});

it('menerima titipan lalu langsung membuka cetak nota dan label', function () {
    $product = $this->world->product();
    ($this->open)($this->world->clerk);

    Livewire::test(ListConsignmentReceipts::class)
        ->callAction('receiveGoods', [
            'member_id' => $this->world->siti->id,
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
        ->fillForm(['member_id' => $this->world->siti->id])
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
        ->fillForm(['member_id' => $this->world->siti->id])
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
    $page()->callAction('toggleConsignment')->assertNotified('Titipan Anggota menyala');
    expect($this->world->cooperative->refresh()->consignment_enabled)->toBeTrue();

    $this->world->receive($this->world->product(), 5);
    $page()->callAction('toggleConsignment')->assertNotified('Titipan Anggota belum diubah');
    expect($this->world->cooperative->refresh()->consignment_enabled)->toBeTrue();

    ($this->open)($this->world->manager);
    $page()->assertActionHidden('toggleConsignment');
});

it('menampilkan izin titipan di pengaturan peran', function () {
    expect(array_keys(ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_STORE]))
        ->toContain('Receive:Consignment', 'Settle:Consignment', 'ViewReport:Consignment')
        ->and(ShieldPermissionUi::opsCustomPermissionOptions())->not->toHaveKey('Receive:Consignment');
});

it('membolehkan bendahara membayar jumlah terbaru setelah haknya berubah saat formulir terbuka', function () {
    $product = $this->world->product();
    $this->world->receive($product, 20);
    $this->world->sell([[$product, 5]]);
    ($this->countAll)($product, 15, 15);
    ($this->open)($this->world->treasurer);
    $page = Livewire::test(ListConsignmentSettlements::class)
        ->mountAction('payConsignor')
        ->fillForm(['member_id' => $this->world->siti->id, 'method' => 'cash']);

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
        ->fillForm(['member_id' => $this->world->siti->id, 'reason' => ConsignmentCount::REASON_PAYOUT]);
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
        ->fillForm(['member_id' => $this->world->siti->id, 'reason' => ConsignmentCount::REASON_PAYOUT]);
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
