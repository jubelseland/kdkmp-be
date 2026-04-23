<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductStockLayer;
use Illuminate\Support\Carbon;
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

        $unitCost = max(0.0, (float) ($inventoryItem->cost_price ?? 0));
        $openedAt = $inventoryItem->created_at ?? now();

        ProductStockLayer::query()->create([
            'product_id' => $product->id,
            'cooperative_id' => $product->cooperative_id,
            'quantity_remaining' => $qty,
            'unit_cost' => round($unitCost, 2),
            'inventory_item_id' => $inventoryItem->id,
            'opened_at' => $openedAt,
        ]);

        $this->refreshProductPurchasePriceFromLayers($product);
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
        $this->assertLayersMatchProductStock($product);

        $remaining = $quantity;
        $totalCost = 0.0;

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('opened_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($layers as $layer) {
            if ($remaining <= 0) {
                break;
            }

            $layerQty = (int) $layer->quantity_remaining;
            if ($layerQty <= 0) {
                continue;
            }

            $take = min($remaining, $layerQty);
            $totalCost += $take * (float) $layer->unit_cost;
            $layer->quantity_remaining = $layerQty - $take;
            $layer->save();
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new RuntimeException(
                "Lapisan FIFO tidak cukup untuk «{$product->name}»: butuh {$quantity} unit, kurang {$remaining}."
            );
        }

        $weighted = round($totalCost / max(1, $quantity), 4);

        $this->refreshProductPurchasePriceFromLayers($product);

        return [
            'total_cost' => round($totalCost, 2),
            'weighted_unit_cost' => $weighted,
        ];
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

        $remaining = $quantity;
        $totalCost = 0.0;

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($layers as $layer) {
            if ($remaining <= 0) {
                break;
            }

            $layerQty = (int) $layer->quantity_remaining;
            if ($layerQty <= 0) {
                continue;
            }

            $take = min($remaining, $layerQty);
            $totalCost += $take * (float) $layer->unit_cost;
            $layer->quantity_remaining = $layerQty - $take;
            $layer->save();
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new RuntimeException(
                "Lapisan stok (LIFO) tidak cukup untuk «{$product->name}»: butuh {$quantity} unit, kurang {$remaining}."
            );
        }

        $weighted = round($totalCost / max(1, $quantity), 4);
        $this->refreshProductPurchasePriceFromLayers($product);

        return [
            'total_cost' => round($totalCost, 2),
            'weighted_unit_cost' => $weighted,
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
