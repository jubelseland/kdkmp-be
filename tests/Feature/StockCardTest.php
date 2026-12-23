<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\Inventories\Pages\EditInventory;
use App\Filament\Resources\Inventories\Pages\ViewInventory;
use App\Filament\Resources\PosTransactions\Pages\ViewPosTransaction;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\StockCard;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderInventoryService;
use App\Services\ProductFifoStockService;
use Database\Seeders\StockCardPermissionSeeder;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

function cardStore(Cooperative $cooperative, bool $official = true): Store
{
    return Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko '.$cooperative->slug,
        'slug' => 'toko-'.$cooperative->slug.($official ? '' : '-warga'),
        'store_type' => 'grocery',
        'is_official' => $official,
        'is_active' => true,
    ]);
}

/** Produk dengan stok dan lapisan FIFO yang sinkron. */
function cardProduct(Store $store, string $sku, int $stock = 10, float $cost = 8000): Product
{
    $product = Product::create([
        'cooperative_id' => $store->cooperative_id,
        'store_id' => $store->id,
        'name' => "Produk {$sku}",
        'sku' => $sku,
        'unit' => 'pcs',
        'purchase_price' => $cost,
        'selling_price' => 15000,
        'stock_quantity' => $stock,
        'is_active' => true,
    ]);

    if ($stock > 0) {
        ProductStockLayer::create([
            'product_id' => $product->id,
            'cooperative_id' => $store->cooperative_id,
            'quantity_remaining' => $stock,
            'unit_cost' => $cost,
            'opened_at' => now()->subDay(),
        ]);
    }

    return $product;
}

function cardSale(Product $product, int $quantity, string $status = 'completed'): PosTransaction
{
    $transaction = PosTransaction::create([
        'cooperative_id' => $product->cooperative_id,
        'store_id' => $product->store_id,
        'cashier_id' => User::factory()->create(['name' => 'Kasir Satu'])->id,
        'payment_method_id' => 1,
        'subtotal' => 15000 * $quantity,
        'total_amount' => 15000 * $quantity,
        'status' => $status,
    ]);

    app(ProductFifoStockService::class)->consumeFifoLayers($product, $quantity);
    PosTransactionDetail::create([
        'pos_transaction_id' => $transaction->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'sku' => $product->sku,
        'conversion_factor' => 1,
        'quantity' => $quantity,
        'unit_price' => 15000,
        'cost_price' => 8000,
        'subtotal' => 15000 * $quantity,
        'profit' => 7000 * $quantity,
    ]);

    return $transaction;
}

/** @return array<int, array{string, int, int}> [jenis, perubahan, sisa] per baris, urut waktu. */
function cardRows(Product $product): array
{
    return StockMovement::query()->where('product_id', $product->id)->orderBy('id')->get()
        ->map(fn (StockMovement $row): array => [$row->type, $row->quantity_change, $row->balance_after])
        ->all();
}

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Kartu',
        'slug' => 'koperasi-kartu',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = cardStore($this->cooperative);
    $this->product = cardProduct($this->store, 'GULA');
});

it('mencatat saldo awal lalu barang masuk, keluar, dan penyesuaian dari menu Inventory', function () {
    $actor = User::factory()->create(['name' => 'Petugas Gudang']);
    $this->actingAs($actor);

    $in = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'pembelian', 'total' => 0, 'reference_number' => 'IN-001']);
    InventoryItem::create(['inventory_id' => $in->id, 'product_id' => $this->product->id, 'cost_price' => 8000, 'stock' => 10, 'quantity' => 5]);

    $out = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'out', 'source' => 'rusak', 'total' => 0, 'reference_number' => 'OUT-001']);
    InventoryItem::create(['inventory_id' => $out->id, 'product_id' => $this->product->id, 'cost_price' => 8000, 'stock' => 15, 'quantity' => 3]);

    $adjustment = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'adjustment', 'source' => 'opname', 'total' => 0, 'reference_number' => 'ADJ-001']);
    InventoryItem::create(['inventory_id' => $adjustment->id, 'product_id' => $this->product->id, 'cost_price' => 8000, 'stock' => 12, 'quantity' => 10]);

    expect(cardRows($this->product))->toBe([
        ['opening', 10, 10],
        ['in', 5, 15],
        ['out', -3, 12],
        ['adjustment', -2, 10],
    ]);

    $row = StockMovement::query()->where('type', 'in')->sole();
    expect($row->reference_number)->toBe('IN-001')
        ->and($row->reference_type)->toBe((new Inventory)->getMorphClass())
        ->and($row->reference_id)->toBe($in->id)
        ->and($row->actor_name)->toBe('Petugas Gudang');
});

it('mencatat koreksi jumlah dan penghapusan baris dokumen sebagai baris baru', function () {
    $in = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'pembelian', 'total' => 0]);
    $item = InventoryItem::create(['inventory_id' => $in->id, 'product_id' => $this->product->id, 'cost_price' => 8000, 'stock' => 10, 'quantity' => 5]);

    $item->update(['quantity' => 4]);
    $item->delete();

    expect(cardRows($this->product))->toBe([
        ['opening', 10, 10],
        ['in', 5, 15],
        ['in', -1, 14],
        ['delete', -4, 10],
    ]);
});

it('mencatat jual 2, retur, lalu hapus transaksi sebagai dua baris', function () {
    $transaction = cardSale($this->product, 2);
    $transaction->update(['status' => 'refunded']);
    $transaction->delete();

    expect(cardRows($this->product))->toBe([
        ['opening', 10, 10],
        ['pos_sale', -2, 8],
        ['return', 2, 10],
    ]);
});

it('mencatat pembatalan, penghapusan transaksi selesai, dan pemulihan', function () {
    $cancelled = cardSale($this->product, 1);
    $cancelled->update(['status' => 'cancelled']);

    $deleted = cardSale($this->product, 3);
    $deleted->delete();
    $deleted->restore();

    expect(cardRows($this->product))->toBe([
        ['opening', 10, 10],
        ['pos_sale', -1, 9],
        ['cancel', 1, 10],
        ['pos_sale', -3, 7],
        ['delete', 3, 10],
        ['restore', -3, 7],
    ]);

    $last = StockMovement::query()->where('product_id', $this->product->id)->latest('id')->first();
    expect($last->balance_after)->toBe($this->product->fresh()->stock_quantity)
        ->and($last->reference_number)->toBe($deleted->transaction_number);
});

it('mencatat pesanan sekali saja saat stok dikembalikan', function () {
    $order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => 1,
        'order_number' => 'ORD-KARTU-1',
        'subtotal' => 30000,
        'total_amount' => 30000,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'order_date' => now(),
    ]);
    OrderDetail::create([
        'order_id' => $order->id,
        'product_id' => $this->product->id,
        'store_id' => $this->store->id,
        'product_name' => 'Gula',
        'product_sku' => 'GULA',
        'unit_price' => 10000,
        'quantity' => 3,
        'subtotal' => 30000,
        'cost_price' => 8000,
    ]);
    app(ProductFifoStockService::class)->consumeFifoLayers($this->product, 3);
    $this->product->decrement('stock_quantity', 3);

    app(OrderInventoryService::class)->restoreForOrder($order);
    app(OrderInventoryService::class)->restoreForOrder($order);

    expect(cardRows($this->product))->toBe([
        ['opening', 7, 7],
        ['cancel', 3, 10],
    ]);
});

it('tidak mencatat kartu stok untuk toko non-resmi', function () {
    $product = cardProduct(cardStore($this->cooperative, official: false), 'WARGA');

    $product->decrement('stock_quantity', 2);

    expect(StockMovement::query()->where('product_id', $product->id)->count())->toBe(0);
});

it('tidak membiarkan baris kartu stok diubah atau dihapus', function () {
    cardSale($this->product, 1);
    $row = StockMovement::query()->where('type', 'pos_sale')->sole();

    expect(fn () => $row->update(['quantity_change' => -5]))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and(StockMovement::query()->where('type', 'pos_sale')->sole()->quantity_change)->toBe(-1);
});

it('menyamakan sisa baris terakhir dengan stok produk setelah banyak perubahan', function () {
    cardSale($this->product, 2);
    cardSale($this->product, 1)->update(['status' => 'refunded']);
    $in = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'pembelian', 'total' => 0]);
    InventoryItem::create(['inventory_id' => $in->id, 'product_id' => $this->product->id, 'cost_price' => 9000, 'stock' => 9, 'quantity' => 6]);

    $last = StockMovement::query()->where('product_id', $this->product->id)->orderByDesc('id')->first();

    expect($last->balance_after)->toBe($this->product->fresh()->stock_quantity)->toBe(14);
});

it('memberi izin kartu stok ke pengurus usaha dan kasir lewat seeder', function () {
    foreach (['Ketua', 'Wakil Ketua Bidang Usaha', 'Bendahara', 'Kasir', 'Sekretaris'] as $name) {
        Role::create(['name' => $name, 'guard_name' => 'web']);
    }

    $this->seed(StockCardPermissionSeeder::class);

    $permission = Permission::where('name', 'ViewStockCard:Product')->sole();
    expect(Role::where('name', 'Kasir')->sole()->hasPermissionTo($permission))->toBeTrue()
        ->and(Role::where('name', 'Bendahara')->sole()->hasPermissionTo($permission))->toBeTrue()
        ->and(Role::where('name', 'Sekretaris')->sole()->hasPermissionTo($permission))->toBeFalse();
});

describe('halaman kartu stok', function () {
    beforeEach(function () {
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->ops()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->cooperative, isQuiet: true);
    });

    it('menampilkan riwayat produk, tersaring per jenis, dan tidak menampilkan produk lain', function () {
        $other = cardProduct($this->store, 'LAIN');
        cardSale($other, 1);
        cardSale($this->product, 2);
        $in = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'pembelian', 'total' => 0]);
        InventoryItem::create(['inventory_id' => $in->id, 'product_id' => $this->product->id, 'cost_price' => 9000, 'stock' => 8, 'quantity' => 4]);

        $mine = StockMovement::query()->where('product_id', $this->product->id)->get();
        $foreign = StockMovement::query()->where('product_id', $other->id)->get();

        Livewire::test(StockCard::class, ['record' => $this->product->id])
            ->assertCanSeeTableRecords($mine)
            ->assertCanNotSeeTableRecords($foreign)
            ->filterTable('type', ['in'])
            ->assertCanSeeTableRecords($mine->where('type', 'in'))
            ->assertCanNotSeeTableRecords($mine->where('type', '!=', 'in'));
    });

    it('menyaring menurut rentang tanggal', function () {
        cardSale($this->product, 1);
        $old = StockMovement::query()->where('type', 'pos_sale')->sole();
        DB::table('stock_movements')->where('id', $old->id)->update(['occurred_at' => now()->subDays(10)]);
        cardSale($this->product, 2);
        $recent = StockMovement::query()->where('type', 'pos_sale')->where('quantity_change', -2)->sole();

        Livewire::test(StockCard::class, ['record' => $this->product->id])
            ->filterTable('occurred_at', ['from' => now()->subDays(2)->toDateString(), 'until' => now()->toDateString()])
            ->assertCanSeeTableRecords([$recent])
            ->assertCanNotSeeTableRecords([$old->fresh()]);
    });

    it('mengekspor kartu stok ke Excel', function () {
        Excel::fake();
        cardSale($this->product, 1);

        Livewire::test(StockCard::class, ['record' => $this->product->id])
            ->callAction('exportExcel');

        Excel::matchByRegex();
        Excel::assertDownloaded('/^Kartu_Stok_.*\.xlsx$/', fn ($export) => $export->collection()->count() === 2);
    });
});

it('menolak pengguna tanpa izin kartu stok', function () {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    expect($user->can('viewStockCard', $this->product))->toBeFalse();

    setPermissionsTeamId($this->cooperative->id);
    Permission::firstOrCreate(['name' => 'ViewStockCard:Product', 'guard_name' => 'web']);
    $user->givePermissionTo('ViewStockCard:Product');

    expect($user->fresh()->can('viewStockCard', $this->product))->toBeTrue();
});

it('mengelompokkan aksi tabel produk ke titik tiga, dan menampilkan langsung bila hanya satu', function (array $abilities, array $expected) {
    Gate::before(fn ($user, string $ability) => in_array($ability, ['viewAny', ...$abilities], true));
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $page = Livewire::test(ListProducts::class)->loadTable()->assertCanSeeTableRecords([$this->product]);

    $visible = collect($page->instance()->getTable()->getRecordActions())
        ->each(fn ($action) => $action->record($this->product))
        ->reject(fn ($action): bool => $action->isHidden())
        ->map(fn ($action): string => $action instanceof ActionGroup ? 'group' : $action->getName())
        ->values()
        ->all();

    expect($visible)->toBe($expected);
})->with([
    'tiga aksi' => [['view', 'update', 'viewStockCard'], ['group']],
    'dua aksi' => [['view', 'viewStockCard'], ['group']],
    'hanya lihat' => [['view'], ['viewDirect']],
]);

it('mengembalikan halaman referensi ke kartu stok asalnya', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    $sale = cardSale($this->product, 1);
    $in = Inventory::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'type' => 'in', 'source' => 'purchase', 'total' => 0]);
    InventoryItem::create(['inventory_id' => $in->id, 'product_id' => $this->product->id, 'cost_price' => 9000, 'stock' => 9, 'quantity' => 1]);
    $card = ProductResource::getUrl('stock-card', ['record' => $this->product]);
    $from = ['kartu_stok' => $this->product->id];

    Livewire::test(StockCard::class, ['record' => $this->product->id])
        ->assertSeeHtml(InventoryResource::getUrl('view', ['record' => $in->id, ...$from]))
        ->assertDontSeeHtml(InventoryResource::getUrl('edit', ['record' => $in->id]));

    Livewire::withQueryParams($from)->test(ViewPosTransaction::class, ['record' => $sale->id])->assertActionHasUrl('back', $card);
    Livewire::withQueryParams($from)->test(ViewInventory::class, ['record' => $in->id])
        ->assertActionHasUrl('back', $card)
        ->assertActionHasUrl('edit', InventoryResource::getUrl('edit', ['record' => $in->id, ...$from]));
    Livewire::withQueryParams([])->test(ViewInventory::class, ['record' => $in->id])
        ->assertActionHasUrl('back', InventoryResource::getUrl('index'));
    Livewire::withQueryParams($from)->test(EditInventory::class, ['record' => $in->id])->assertActionHasUrl('back_to_stock_card', $card);

    // Dibuka dari tempat lain, atau penandanya tidak sah: kembali ke daftar seperti biasa.
    foreach ([[], ['kartu_stok' => 'abc'], ['kartu_stok' => 999999]] as $query) {
        Livewire::withQueryParams($query)->test(ViewPosTransaction::class, ['record' => $sale->id])
            ->assertActionHasUrl('back', PosTransactionResource::getUrl('index'));
    }
});
