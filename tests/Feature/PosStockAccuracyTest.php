<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\ProductFifoStockService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Akurasi Stok',
        'slug' => 'koperasi-akurasi-stok',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->store = accuracyStore('resmi', official: true);
});

function accuracyStore(string $slug, bool $official): Store
{
    return Store::create([
        'cooperative_id' => test()->cooperative->id,
        'name' => "Toko {$slug}",
        'slug' => "toko-{$slug}",
        'store_type' => 'grocery',
        'is_official' => $official,
        'is_active' => true,
    ]);
}

function accuracyProduct(Store $store, string $sku, int $stock, float $cost): Product
{
    return Product::create([
        'cooperative_id' => test()->cooperative->id,
        'store_id' => $store->id,
        'name' => "Barang {$sku}",
        'sku' => $sku,
        'unit' => 'pcs',
        'purchase_price' => $cost,
        'selling_price' => 15000,
        'stock_quantity' => $stock,
        'is_active' => true,
    ]);
}

function accuracyLayer(Product $product, int $quantity, float $cost): void
{
    ProductStockLayer::create([
        'product_id' => $product->id,
        'cooperative_id' => $product->cooperative_id,
        'quantity_remaining' => $quantity,
        'unit_cost' => $cost,
        'opened_at' => now()->subDay(),
    ]);
}

function accuracyLayers(Product $product): int
{
    return app(ProductFifoStockService::class)->remainingQuantityForProduct($product->id);
}

it('menjual barang berharga modal nol tanpa memotong FIFO dua kali', function () {
    $product = accuracyProduct($this->store, 'NOL', 5, 0);
    accuracyLayer($product, 5, 0);
    $transaction = PosTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => User::factory()->create()->id,
        'payment_method_id' => 1,
        'subtotal' => 15000,
        'total_amount' => 15000,
        'status' => 'completed',
    ]);

    app(ProductFifoStockService::class)->consumeFifoLayers($product, 1);
    PosTransactionDetail::create([
        'pos_transaction_id' => $transaction->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'sku' => $product->sku,
        'conversion_factor' => 1,
        'quantity' => 1,
        'unit_price' => 15000,
        'cost_price' => 0,
        'subtotal' => 15000,
        'profit' => 15000,
    ]);

    expect($product->fresh()->stock_quantity)->toBe(4)
        ->and(accuracyLayers($product))->toBe(4);
});

it('memasukkan semua baris opname ke satu jurnal', function () {
    foreach (['1101' => 'Kas', '1301' => 'Persediaan', '5101' => 'HPP', '5401' => 'Beban Lainnya'] as $code => $name) {
        ChartOfAccount::firstOrCreate(['code' => $code], ['name' => $name, 'type' => 'asset', 'is_active' => true]);
    }
    $codes = (new ReflectionMethod(AutoJournalService::class, 'getAccountCodesForStoreType'))
        ->invoke(null, 'grocery');
    foreach ([$codes['persediaan'], $codes['hpp']] as $code) {
        ChartOfAccount::firstOrCreate(['code' => $code], ['name' => "Akun {$code}", 'type' => 'asset', 'is_active' => true]);
    }

    $first = accuracyProduct($this->store, 'A', 10, 10000);
    accuracyLayer($first, 10, 10000);
    $second = accuracyProduct($this->store, 'B', 10, 10000);
    accuracyLayer($second, 10, 10000);
    $third = accuracyProduct($this->store, 'C', 10, 10000);
    accuracyLayer($third, 10, 10000);

    $inventory = Inventory::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'type' => 'adjustment',
        'source' => 'opname',
        'total' => 0,
    ]);
    $count = fn (Product $product, int $target) => InventoryItem::create([
        'inventory_id' => $inventory->id,
        'product_id' => $product->id,
        'cost_price' => 10000,
        'stock' => 10,
        'quantity' => $target,
    ]);

    $count($first, 4);
    $number = JournalEntry::query()->sole()->journal_number;
    $count($second, 5);
    $count($third, 12);

    $journal = JournalEntry::query()->sole();

    expect($journal->journal_number)->toBe($number)
        ->and($journal->total_debit)->toBe(130000.0)
        ->and($journal->total_credit)->toBe(130000.0)
        ->and($journal->details()->count())->toBe(4);
});

it('menyusulkan lapisan untuk stok yang diketik di toko non-resmi', function () {
    $product = accuracyProduct(accuracyStore('warga', official: false), 'MANUAL', 8, 7000);

    $result = app(ProductFifoStockService::class)->consumeFifoLayers($product, 3);
    $product->decrement('stock_quantity', 3);

    expect($result['weighted_unit_cost'])->toBe(7000.0)
        ->and(accuracyLayers($product))->toBe(5);

    // Penjual menurunkan stok lewat form, lalu ada pesanan lagi.
    $product->update(['stock_quantity' => 2]);
    app(ProductFifoStockService::class)->consumeFifoLayers($product, 1);

    expect(accuracyLayers($product))->toBe(1);
});

it('tetap menolak stok toko resmi yang tidak sinkron', function () {
    $product = accuracyProduct($this->store, 'RESMI', 8, 7000);

    expect(fn () => app(ProductFifoStockService::class)->consumeFifoLayers($product, 1))
        ->toThrow(RuntimeException::class, 'FIFO tidak sinkron');
});

it('memperbaiki lapisan lewat perintah hanya bila diminta', function () {
    $product = accuracyProduct($this->store, 'PERBAIKI', 8, 7000);

    $this->artisan('app:rebuild-product-stock-layers')->assertSuccessful();
    expect(accuracyLayers($product))->toBe(0);

    $this->artisan('app:rebuild-product-stock-layers', ['--apply' => true])->assertSuccessful();
    expect(accuracyLayers($product))->toBe(8);
});
