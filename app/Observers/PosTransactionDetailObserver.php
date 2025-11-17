<?php

namespace App\Observers;

use App\Models\PosTransactionDetail;
use Illuminate\Support\Facades\DB;

class PosTransactionDetailObserver
{
    /**
     * Handle the PosTransactionDetail "created" event.
     * Decrease product stock based on sold quantity.
     */
    public function created(PosTransactionDetail $detail): void
    {
        $product = $detail->product;
        if ($product && $this->isOfficialPos($detail)) {
            $product->decrement('stock_quantity', $detail->quantity);
        }
    }

    /**
     * Handle the PosTransactionDetail "updated" event.
     * Adjust stock if quantity changed.
     */
    public function updated(PosTransactionDetail $detail): void
    {
        if ($detail->isDirty('quantity')) {
            $oldQty = (int) $detail->getOriginal('quantity');
            $newQty = (int) $detail->quantity;
            $delta = $newQty - $oldQty; // positive => need to decrease more, negative => return some stock
            // For sales: decreasing stock corresponds to negative delta
            if ($this->isOfficialPos($detail)) {
                $this->applyStockDelta($detail, -1 * $delta);
            }
        }
    }

    /**
     * Handle the PosTransactionDetail "deleted" event.
     * Return product stock when a sale line is removed/cancelled.
     */
    public function deleted(PosTransactionDetail $detail): void
    {
        if ($this->isOfficialPos($detail)) {
            $this->applyStockDelta($detail, (int) $detail->quantity);
        }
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

    /**
     * Check if the detail belongs to an official store POS.
     */
    protected function isOfficialPos(PosTransactionDetail $detail): bool
    {
        $store = optional($detail->posTransaction)->store;
        return (bool) optional($store)->is_official;
    }
}