<?php

namespace App\Observers;

use App\Models\ConsignmentEntry;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PosTransactionDetailObserver
{
    /**
     * Handle the PosTransactionDetail "created" event.
     * Decrease product stock based on sold quantity.
     */
    public function created(PosTransactionDetail $detail): void
    {
        $transaction = $this->officialTransaction($detail);
        if (! $transaction) {
            return;
        }

        $qty = (int) ($detail->quantity ?? 0);
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        $baseQty = $qty * $factor;
        if ($baseQty <= 0) {
            return;
        }

        // Lapisan FIFO dikonsumsi oleh pembuat detail (kasir / sinkron offline) sebelum create().
        // Harga modal 0 adalah nilai sah, jadi tidak boleh dipakai sebagai tanda "belum dialokasikan".
        DB::transaction(function () use ($detail, $baseQty, $transaction) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            $product->decrement('stock_quantity', $baseQty);
            $this->recordMovement($product, StockMovement::TYPE_POS_SALE, -$baseQty, $transaction);
        });
    }

    /**
     * Baris barang titipan punya catatan hak penitip, jadi jumlah dan harganya tidak boleh diubah.
     */
    public function updating(PosTransactionDetail $detail): void
    {
        if ($detail->isDirty(['product_id', 'quantity', 'conversion_factor', 'unit_price', 'discount_per_item', 'subtotal'])) {
            $this->assertNotConsigned($detail);
        }
    }

    public function deleting(PosTransactionDetail $detail): void
    {
        $this->assertNotConsigned($detail);
    }

    /**
     * Handle the PosTransactionDetail "updated" event.
     * Adjust stock if quantity changed.
     */
    public function updated(PosTransactionDetail $detail): void
    {
        $transaction = $this->officialTransaction($detail);
        if (! $transaction || ! $detail->isDirty('quantity')) {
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

        DB::transaction(function () use ($detail, $delta, $fifo, $transaction) {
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
                $this->recordMovement($product, StockMovement::TYPE_POS_SALE, -$delta, $transaction, 'Jumlah baris transaksi ditambah');

                return;
            }

            // Kurangi kuantitas jual → kembalikan stok + lapisan.
            $returnQty = abs($delta);
            $product->increment('stock_quantity', $returnQty);
            $this->recordMovement($product, StockMovement::TYPE_RETURN, $returnQty, $transaction, 'Jumlah baris transaksi dikurangi');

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
        $transaction = $this->officialTransaction($detail);
        if (! $transaction) {
            return;
        }

        $qty = (int) ($detail->quantity ?? 0);
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));
        $baseQty = $qty * $factor;
        if ($baseQty <= 0) {
            return;
        }

        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($detail, $baseQty, $fifo, $transaction) {
            $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
            if (! $product) {
                return;
            }

            $product->increment('stock_quantity', $baseQty);
            $this->recordMovement($product, StockMovement::TYPE_RETURN, $baseQty, $transaction, 'Baris transaksi dihapus');
            $unitCostPerTransaction = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
            $fifo->restoreAfterSale($product, $baseQty, $this->transactionToBaseUnitCost($detail, $unitCostPerTransaction));
        });
    }

    private function assertNotConsigned(PosTransactionDetail $detail): void
    {
        if (ConsignmentEntry::query()->where('pos_transaction_detail_id', $detail->id)->exists()) {
            throw new RuntimeException("{$detail->product_name} adalah barang titipan anggota, jadi barisnya tidak bisa diubah. Lakukan return transaksinya.");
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
        return $this->officialTransaction($detail) !== null;
    }

    protected function officialTransaction(PosTransactionDetail $detail): ?PosTransaction
    {
        $transaction = PosTransaction::withTrashed()
            ->whereKey($detail->pos_transaction_id)
            ->first();

        if (! $transaction || $transaction->trashed() || $transaction->status !== 'completed') {
            return null;
        }

        return optional($transaction->store)->is_official ? $transaction : null;
    }

    protected function recordMovement(Product $product, string $type, int $delta, PosTransaction $transaction, ?string $note = null): void
    {
        app(StockMovementService::class)->record(
            $product,
            $type,
            $delta,
            $transaction,
            $transaction->transaction_number,
            $transaction->cashier_id ? (int) $transaction->cashier_id : null,
            $note,
        );
    }
}
