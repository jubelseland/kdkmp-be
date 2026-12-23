<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Inventories\Pages\CreateInventory;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\OrderInventoryService;
use App\Services\ProductFifoStockService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Jurnal Stok',
        'slug' => 'koperasi-jurnal-stok',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Jurnal',
        'slug' => 'toko-jurnal',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Gula',
        'sku' => 'GLA',
        'unit' => 'pcs',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 10,
        'unit_cost' => 8000,
        'opened_at' => now()->subDay(),
    ]);
});

/** Pesanan 3 barang yang stoknya sudah dipotong seperti saat checkout. */
function orderWithDeductedStock(string $status): Order
{
    $order = Order::create([
        'cooperative_id' => test()->cooperative->id,
        'member_id' => 1,
        'order_number' => 'ORD-STOK-1',
        'subtotal' => 45000,
        'total_amount' => 45000,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'order_date' => now(),
    ]);
    OrderDetail::create([
        'order_id' => $order->id,
        'product_id' => test()->product->id,
        'store_id' => test()->store->id,
        'product_name' => 'Gula',
        'product_sku' => 'GLA',
        'conversion_factor' => 1,
        'unit_price' => 15000,
        'quantity' => 3,
        'subtotal' => 45000,
        'cost_price' => 8000,
    ]);
    app(ProductFifoStockService::class)->consumeFifoLayers(test()->product, 3);
    test()->product->fresh()->decrement('stock_quantity', 3);
    Order::query()->whereKey($order->id)->update(['status' => $status]);

    return $order->fresh();
}

function expectStock(int $stock): void
{
    expect(test()->product->fresh()->stock_quantity)->toBe($stock)
        ->and((int) ProductStockLayer::query()->sum('quantity_remaining'))->toBe($stock);
}

it('mengembalikan stok saat pesanan yang belum selesai dihapus', function (string $status) {
    $order = orderWithDeductedStock($status);
    expectStock(7);

    $order->delete();
    expectStock(10);

    $order->forceDelete();
    expectStock(10);
})->with(['pending', 'confirmed', 'processed', 'on_delivery', 'delivered']);

it('mengembalikan stok saat pesanan dihapus permanen langsung', function () {
    orderWithDeductedStock('pending')->forceDelete();

    expectStock(10);
});

it('memotong lagi stok saat pesanan dipulihkan', function () {
    $order = orderWithDeductedStock('processed');
    $order->delete();

    $order->restore();

    expectStock(7);
    expect($order->fresh()->stock_restored_at)->toBeNull();
});

it('tidak mengembalikan stok dua kali untuk pesanan yang sudah dibatalkan', function () {
    $order = orderWithDeductedStock('processed');
    app(OrderInventoryService::class)->restoreForOrder($order);
    Order::query()->whereKey($order->id)->update(['status' => 'cancelled']);

    $order->fresh()->delete();

    expectStock(10);
});

it('menjurnal barang keluar dengan harga FIFO, bukan harga di form', function () {
    seedInventoryAccounts();
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 5,
        'unit_cost' => 11000,
        'opened_at' => now(),
    ]);
    $this->product->update(['stock_quantity' => 15]);
    $inventory = Inventory::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'type' => 'out',
        'source' => 'damaged',
        'total' => 120000,
    ]);

    // 12 barang = 10 x 8.000 + 2 x 11.000 = 102.000
    $item = InventoryItem::create([
        'inventory_id' => $inventory->id,
        'product_id' => $this->product->id,
        'cost_price' => 10000,
        'stock' => 15,
        'quantity' => 12,
    ]);

    expect((float) $item->fresh()->cost_price)->toBe(8500.0)
        ->and((float) $inventory->fresh()->total)->toBe(102000.0)
        ->and(JournalEntry::query()->sole()->total_debit)->toBe(102000.0);
});

it('menerima stok 0 pada penyesuaian lewat form', function () {
    seedInventoryAccounts();
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    Livewire::test(CreateInventory::class)
        ->fillForm([
            'store_id' => $this->store->id,
            'type' => 'adjustment',
            'source' => 'opname',
            'inventoryItems' => [
                ['product_id' => $this->product->id, 'cost_price' => '8.000', 'stock' => 10, 'quantity' => 0],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expectStock(0);
});

function seedInventoryAccounts(): void
{
    $codes = (new ReflectionMethod(AutoJournalService::class, 'getAccountCodesForStoreType'))->invoke(null, 'grocery');

    foreach (['1101', '5401', $codes['persediaan'], $codes['hpp']] as $code) {
        ChartOfAccount::firstOrCreate(['code' => $code], ['name' => "Akun {$code}", 'type' => 'asset', 'is_active' => true]);
    }
}
