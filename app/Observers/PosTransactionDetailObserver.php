<?php

namespace App\Observers;

use App\Models\PosTransaction;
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
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        $baseQty = $qty * $factor;
        if ($baseQty <= 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $baseQty, $fifo) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            // Jika detail dibuat tanpa alokasi FIFO (mis. input manual), alokasikan sekarang.
            // Normalnya cost_price sudah di-set per transaction unit oleh Pos::checkout() sebelum create(),
            // sehingga cabang ini hanya sebagai fallback untuk data yang dibuat dari luar POS.
            if ((float) ($detail->cost_price ?? 0) <= 0) {
                $alloc = $fifo->consumeFifoLayers($product, $baseQty);
                $transactionUnitCost = $this->baseToTransactionUnitCost($detail, (float) $alloc['weighted_unit_cost']);
                $detail->forceFill([
                    'cost_price' => $transactionUnitCost,
                    'profit' => $this->recalculateProfit($detail, $transactionUnitCost),
                ])->save();
            }

            $product->decrement('stock_quantity', $baseQty);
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
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        $delta = ($newQty - $oldQty) * $factor; // positive => need to decrease more, negative => return some stock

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
                $newUnitCost = $unitCost > 0
                    ? $unitCost
                    : $this->baseToTransactionUnitCost($detail, (float) $alloc['weighted_unit_cost']);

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

            $unitCostPerTransaction = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
            $fifo->restoreAfterSale($product, $returnQty, $this->transactionToBaseUnitCost($detail, $unitCostPerTransaction));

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
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        $baseQty = $qty * $factor;
        if ($baseQty <= 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $baseQty, $fifo) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            $product->increment('stock_quantity', $baseQty);
            $unitCostPerTransaction = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
            $fifo->restoreAfterSale($product, $baseQty, $this->transactionToBaseUnitCost($detail, $unitCostPerTransaction));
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
     * Perbaiki HPP/profit jika cost_price masih tersimpan per base unit (pcs)
     * padahal harga jual per unit transaksi (dus).
     */
    protected function normalizeMultiUnitCostAndProfit(PosTransactionDetail $detail): void
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        if ($factor <= 1) {
            return;
        }

        $cost = (float) ($detail->cost_price ?? 0);
        if ($cost <= 0) {
            return;
        }

        $unit = (float) ($detail->unit_price ?? 0);
        $disc = (float) ($detail->discount_per_item ?? 0);
        $netUnit = max(0.0, $unit - $disc);
        $qty = (int) ($detail->quantity ?? 0);
        $lineTotal = $netUnit * $qty;

        $scaledCost = $cost * $factor;
        if ($scaledCost <= $lineTotal && $cost < $netUnit) {
            $detail->forceFill([
                'cost_price' => $scaledCost,
                'profit' => $this->recalculateProfit($detail, $scaledCost),
            ])->saveQuietly();
        }
    }

    protected function baseToTransactionUnitCost(PosTransactionDetail $detail, float $baseUnitCost): float
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));

        return $baseUnitCost * $factor;
    }

    protected function transactionToBaseUnitCost(PosTransactionDetail $detail, float $transactionUnitCost): float
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));

        return $transactionUnitCost / $factor;
    }

    /**
     * Check if the detail belongs to an active official store POS transaction.
     *
     * Detail yang diubah/dihapus setelah transaksi dibatalkan, diretur, atau dihapus tidak boleh
     * mengubah stok lagi karena observer transaksi sudah mengembalikannya.
     */
    protected function isOfficialPos(PosTransactionDetail $detail): bool
    {
        $transaction = PosTransaction::withTrashed()
            ->whereKey($detail->pos_transaction_id)
            ->first();

        if (! $transaction || $transaction->trashed() || $transaction->status !== 'completed') {
            return false;
        }

        $store = $transaction->store;

        return (bool) optional($store)->is_official;
    }
}
