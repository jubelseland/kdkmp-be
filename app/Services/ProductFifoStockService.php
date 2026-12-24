<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Support\FifoLayerCostCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

class ProductFifoStockService
{
    /**
     * Total qty yang masih ada di lapisan FIFO untuk produk.
     */
    public function remainingQuantityForProduct(int $productId): int
    {
        return (int) ProductStockLayer::query()
            ->where('product_id', $productId)
            ->sum('quantity_remaining');
    }

    /**
     * Pastikan jumlah lapisan = stok SKU (wajib sebelum konsumsi FIFO).
     */
    public function assertLayersMatchProductStock(Product $product): void
    {
        $layers = $this->remainingQuantityForProduct((int) $product->id);
        $stock = (int) ($product->stock_quantity ?? 0);

        if ($layers !== $stock) {
            throw new RuntimeException(
                "FIFO tidak sinkron untuk produk «{$product->name}» (#{$product->id}): stok={$stock}, lapisan={$layers}. Sesuaikan stok lewat barang masuk/keluar atau hubungi admin."
            );
        }
    }

    /**
     * Samakan lapisan FIFO dengan stok produk (stok dianggap benar). Kekurangan lapisan ditambah dengan
     * harga beli produk; kelebihan dikurangi dari lapisan tertua.
     *
     * @return int Selisih yang disesuaikan (positif = lapisan ditambah).
     */
    public function reconcileLayersWithStock(Product $product): int
    {
        $difference = (int) $product->stock_quantity - $this->remainingQuantityForProduct((int) $product->id);

        if ($difference > 0) {
            ProductStockLayer::query()->create([
                'product_id' => $product->id,
                'cooperative_id' => $product->cooperative_id,
                'quantity_remaining' => $difference,
                'unit_cost' => round(max(0.0, (float) $product->purchase_price), 2),
                'inventory_item_id' => null,
                'opened_at' => now(),
            ]);
        }

        if ($difference < 0) {
            $excess = -$difference;
            $layers = ProductStockLayer::query()
                ->where('product_id', $product->id)
                ->where('quantity_remaining', '>', 0)
                ->orderBy('opened_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($layers as $layer) {
                $take = min($excess, (int) $layer->quantity_remaining);
                $layer->quantity_remaining -= $take;
                $layer->save();
                $excess -= $take;

                if ($excess === 0) {
                    break;
                }
            }
        }

        return $difference;
    }

    /**
     * Tambah lapisan dari barang masuk inventory (satu baris inventory item).
     *
     * @param  int|null  $quantityForLayer  Jumlah unit untuk lapisan (mis. delta saat item di-update); default = quantity baris.
     */
    public function addInboundFromInventoryItem(InventoryItem $inventoryItem, ?int $quantityForLayer = null): void
    {
        $inventory = $inventoryItem->inventory;
        if (! $inventory || $inventory->type !== 'in') {
            return;
        }

        $qty = $quantityForLayer ?? (int) ($inventoryItem->quantity ?? 0);
        if ($qty <= 0) {
            return;
        }

        $product = $inventoryItem->product;
        if (! $product) {
            return;
        }

        $openedAt = $inventoryItem->created_at ?? now();

        // Nilai lapisan mengikuti nota (bukan harga dasar yang sudah dibulatkan) supaya sama dengan jurnal.
        $total = $this->inboundValue($inventoryItem, $qty);

        $this->createInboundLayers($product, $qty, $total, $inventoryItem->id, $openedAt);
        $this->refreshProductPurchasePriceFromLayers($product);
    }

    /**
     * Buat ulang lapisan satu baris barang masuk sesuai jumlah dan nilai nota terbaru.
     * Hanya untuk baris yang barangnya belum ada yang keluar.
     */
    public function replaceInboundLayers(InventoryItem $inventoryItem): void
    {
        $product = $inventoryItem->product;
        if (! $product) {
            return;
        }

        ProductStockLayer::query()->where('inventory_item_id', $inventoryItem->id)->where('product_id', $product->id)->delete();
        $this->createInboundLayers($product, (int) $inventoryItem->quantity, $inventoryItem->lineTotal(), $inventoryItem->id, $inventoryItem->created_at ?? now());
        $this->refreshProductPurchasePriceFromLayers($product);
    }

    /**
     * Nilai barang masuk untuk $qty unit dasar dari satu baris inventory.
     */
    private function inboundValue(InventoryItem $inventoryItem, int $qty): float
    {
        if ($inventoryItem->line_total === null) {
            return round(max(0.0, (float) ($inventoryItem->cost_price ?? 0)) * $qty, 2);
        }

        // Koreksi jumlah: hanya selisih nilai yang menjadi lapisan baru.
        if ($qty !== (int) $inventoryItem->quantity && $inventoryItem->wasChanged('line_total')) {
            $previous = (float) ($inventoryItem->getOriginal('line_total') ?? 0);

            return round(max(0.0, (float) $inventoryItem->line_total - $previous), 2);
        }

        return round(max(0.0, (float) $inventoryItem->line_total), 2);
    }

    /**
     * Buat lapisan FIFO bernilai tepat $total. Harga per unit dibulatkan ke sen; sisa pembulatan
     * dibagikan ke beberapa unit (1 sen per unit) sehingga jumlah nilai lapisan = nilai nota.
     */
    private function createInboundLayers(Product $product, int $qty, float $total, int $inventoryItemId, mixed $openedAt): void
    {
        $cents = (int) round($total * 100);
        $perUnit = intdiv($cents, $qty);
        $remainder = $cents - $perUnit * $qty;

        $parts = [[$qty - $remainder, $perUnit]];
        if ($remainder > 0) {
            $parts[] = [$remainder, $perUnit + 1];
        }

        foreach ($parts as [$partQty, $partCents]) {
            if ($partQty <= 0) {
                continue;
            }

            ProductStockLayer::query()->create([
                'product_id' => $product->id,
                'cooperative_id' => $product->cooperative_id,
                'quantity_remaining' => $partQty,
                'unit_cost' => $partCents / 100,
                'inventory_item_id' => $inventoryItemId,
                'opened_at' => $openedAt,
            ]);
        }
    }

    /**
     * Kurangi stok menurut FIFO (penjualan POS resmi, penjualan marketplace, atau barang keluar inventory).
     *
     * @return array{total_cost: float, weighted_unit_cost: float}
     */
    public function consumeFifoLayers(Product $product, int $quantity): array
    {
        if ($quantity <= 0) {
            return ['total_cost' => 0.0, 'weighted_unit_cost' => 0.0];
        }

        $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

        // Stok toko non-resmi diketik langsung di form produk, jadi lapisan disusulkan sebelum dijual.
        if ($product->store && ! $product->store->is_official) {
            $this->reconcileLayersWithStock($product);
        }

        $this->assertLayersMatchProductStock($product);

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('opened_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->values();

        return $this->applyLayerConsumption($product, $layers, $quantity, 'FIFO');
    }

    /**
     * Kurangi lapisan dari batch paling baru (untuk membalikkan barang masuk / koreksi qty masuk).
     *
     * @return array{total_cost: float, weighted_unit_cost: float}
     */
    public function consumeLifoLayers(Product $product, int $quantity): array
    {
        if ($quantity <= 0) {
            return ['total_cost' => 0.0, 'weighted_unit_cost' => 0.0];
        }

        $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
        $this->assertLayersMatchProductStock($product);

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get()
            ->values();

        return $this->applyLayerConsumption($product, $layers, $quantity, 'LIFO');
    }

    /**
     * @param  Collection<int, ProductStockLayer>  $layers
     * @return array{total_cost: float, weighted_unit_cost: float}
     */
    private function applyLayerConsumption(Product $product, $layers, int $quantity, string $method): array
    {
        $layerData = $layers->map(fn (ProductStockLayer $layer): array => [
            'quantity_remaining' => (int) $layer->quantity_remaining,
            'unit_cost' => (float) $layer->unit_cost,
        ])->all();

        try {
            $result = FifoLayerCostCalculator::consume($layerData, $quantity);
        } catch (InvalidArgumentException) {
            throw new RuntimeException(
                "Lapisan stok ({$method}) tidak cukup untuk «{$product->name}»: butuh {$quantity} unit."
            );
        }

        foreach ($result['consumptions'] as $consumption) {
            $layer = $layers[$consumption['index']];
            $layer->quantity_remaining = $consumption['quantity_remaining'];
            $layer->save();
        }

        $this->refreshProductPurchasePriceFromLayers($product);

        return [
            'total_cost' => $result['total_cost'],
            'weighted_unit_cost' => $result['weighted_unit_cost'],
        ];
    }

    /**
     * Hapus lapisan yang terikat ke satu baris inventory masuk (mis. saat baris dihapus).
     */
    public function deleteLayersForInventoryItem(int $inventoryItemId, ?int $productId = null): void
    {
        $q = ProductStockLayer::query()->where('inventory_item_id', $inventoryItemId);
        if ($productId) {
            $q->where('product_id', $productId);
        }
        $q->delete();

        if ($productId) {
            $p = Product::query()->find($productId);
            if ($p) {
                $this->refreshProductPurchasePriceFromLayers($p);
            }
        }
    }

    /**
     * Kembalikan stok ke lapisan FIFO (retur POS / pembatalan order) — lapisan baru dijual duluan.
     */
    public function restoreAfterSale(Product $product, int $quantity, float $unitCost): void
    {
        if ($quantity <= 0) {
            return;
        }

        $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

        $minOpened = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->min('opened_at');

        $openedAt = $minOpened
            ? Carbon::parse($minOpened)->subSecond()
            : now();

        ProductStockLayer::query()->create([
            'product_id' => $product->id,
            'cooperative_id' => $product->cooperative_id,
            'quantity_remaining' => $quantity,
            'unit_cost' => round(max(0.0, $unitCost), 2),
            'inventory_item_id' => null,
            'opened_at' => $openedAt,
        ]);

        $this->refreshProductPurchasePriceFromLayers($product);
    }

    /**
     * Update kolom purchase_price produk sebagai rata-rata tertimbang dari lapisan tersisa (tampilan / referensi).
     */
    public function refreshProductPurchasePriceFromLayers(Product $product): void
    {
        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->get(['quantity_remaining', 'unit_cost']);

        if ($layers->isEmpty()) {
            return;
        }

        $sumQty = $layers->sum('quantity_remaining');
        if ($sumQty <= 0) {
            return;
        }

        $sumValue = $layers->sum(fn ($l) => (int) $l->quantity_remaining * (float) $l->unit_cost);
        $avg = round($sumValue / $sumQty, 2);

        $product->forceFill(['purchase_price' => $avg])->saveQuietly();
    }
}
