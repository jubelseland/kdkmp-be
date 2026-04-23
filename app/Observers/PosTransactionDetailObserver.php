<?php

namespace App\Observers;

use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Services\ProductFifoStockService;
use Illuminate\Support\Facades\DB;

class PosTransactionDetailObserver
{
    /**
     * Handle the PosTransactionDetail "created" event.
     * Decrease product stock based on sold quantity.
     */
    public function created(PosTransactionDetail $detail): void
    {
        if (! $this->isOfficialPos($detail)) {
            return;
        }

        $qty = (int) ($detail->quantity ?? 0);
        if ($qty <= 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $qty, $fifo) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            // Jika detail dibuat tanpa alokasi FIFO (mis. input manual), alokasikan sekarang.
            if ((float) ($detail->cost_price ?? 0) <= 0) {
                $alloc = $fifo->consumeFifoLayers($product, $qty);
                $detail->forceFill([
                    'cost_price' => $alloc['weighted_unit_cost'],
                    'profit' => $this->recalculateProfit($detail, (float) $alloc['weighted_unit_cost']),
                ])->save();
            }

            $product->decrement('stock_quantity', $qty);
        });
    }

    /**
     * Handle the PosTransactionDetail "updated" event.
     * Adjust stock if quantity changed.
     */
    public function updated(PosTransactionDetail $detail): void
    {
        if (! $this->isOfficialPos($detail) || ! $detail->isDirty('quantity')) {
            return;
        }

        $oldQty = (int) $detail->getOriginal('quantity');
        $newQty = (int) ($detail->quantity ?? 0);
        $delta = $newQty - $oldQty; // positive => need to decrease more, negative => return some stock

        if ($delta === 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $delta, $fifo) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            if ($delta > 0) {
                // Tambah kuantitas jual → konsumsi FIFO tambahan.
                $alloc = $fifo->consumeFifoLayers($product, $delta);
                $unitCost = (float) ($detail->cost_price ?? 0);
                $newUnitCost = $unitCost > 0 ? $unitCost : (float) $alloc['weighted_unit_cost'];

                $detail->forceFill([
                    'cost_price' => $newUnitCost,
                    'profit' => $this->recalculateProfit($detail, $newUnitCost),
                ])->save();

                $product->decrement('stock_quantity', $delta);

                return;
            }

            // Kurangi kuantitas jual → kembalikan stok + lapisan.
            $returnQty = abs($delta);
            $product->increment('stock_quantity', $returnQty);

            $unitCost = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
            $fifo->restoreAfterSale($product, $returnQty, $unitCost);

            $detail->forceFill([
                'profit' => $this->recalculateProfit($detail, (float) ($detail->cost_price ?? 0)),
            ])->save();
        });
    }

    /**
     * Handle the PosTransactionDetail "deleted" event.
     * Return product stock when a sale line is removed/cancelled.
     */
    public function deleted(PosTransactionDetail $detail): void
    {
        if (! $this->isOfficialPos($detail)) {
            return;
        }

        $qty = (int) ($detail->quantity ?? 0);
        if ($qty <= 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $qty, $fifo) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            $product->increment('stock_quantity', $qty);
            $unitCost = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
            $fifo->restoreAfterSale($product, $qty, $unitCost);
        });
    }

    /**
     * Safely apply stock delta to related product.
     */
    protected function applyStockDelta(PosTransactionDetail $detail, int $delta): void
    {
        $product = $detail->product;
        if (! $product || $delta === 0) {
            return;
        }

        DB::transaction(function () use ($product, $delta) {
            $product->refresh();
            $currentStock = (int) ($product->stock_quantity ?? 0);
            $newStock = max(0, $currentStock + $delta);
            $product->forceFill(['stock_quantity' => $newStock])->save();
        });
    }

    protected function recalculateProfit(PosTransactionDetail $detail, float $unitCost): float
    {
        $qty = (int) ($detail->quantity ?? 0);
        $unit = (float) ($detail->unit_price ?? 0);
        $discPerItem = (float) ($detail->discount_per_item ?? 0);
        $netUnit = max(0.0, $unit - $discPerItem);

        return round(($netUnit - $unitCost) * $qty, 2);
    }

    /**
     * Check if the detail belongs to an official store POS.
     */
    protected function isOfficialPos(PosTransactionDetail $detail): bool
    {
        $store = optional($detail->posTransaction)->store;

        return (bool) optional($store)->is_official;
    }
}
