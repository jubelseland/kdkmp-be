<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class OrderInventoryService
{
    public function __construct(
        private readonly ProductFifoStockService $fifoStockService,
        private readonly StockMovementService $stockMovements,
    ) {}

    /**
     * Kembalikan stok SKU + lapisan FIFO untuk seluruh item order.
     *
     * Idempotent: dilindungi kolom `stock_restored_at` yang dibaca ulang
     * di bawah lock, sehingga pemanggilan ganda (API + observer) tidak
     * pernah mengembalikan stok dua kali.
     */
    public function restoreForOrder(Order $order, string $movementType = StockMovement::TYPE_CANCEL): void
    {
        DB::transaction(function () use ($order, $movementType): void {
            // withTrashed: restore juga dipanggil dari event deleted (soft delete) di observer.
            $lockedOrder = Order::withTrashed()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder || $lockedOrder->stock_restored_at !== null) {
                return;
            }

            $details = $lockedOrder->orderDetails()->orderBy('product_id')->get();

            $productIds = $details->pluck('product_id')->filter()->unique()->sort()->values();

            // Lock produk dengan urutan id ASC yang deterministik untuk menghindari deadlock.
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($details as $detail) {
                $product = $products->get($detail->product_id);

                if (! $product) {
                    continue;
                }

                $factor = max(1, (int) ($detail->conversion_factor ?? 1));
                $baseQty = (int) $detail->quantity * $factor;

                if ($baseQty <= 0) {
                    continue;
                }

                $product->increment('stock_quantity', $baseQty);
                $this->stockMovements->record($product, $movementType, $baseQty, $lockedOrder, $lockedOrder->order_number, $lockedOrder->user_id ? (int) $lockedOrder->user_id : null);
                $costPerTransactionUnit = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
                $this->fifoStockService->restoreAfterSale($product, $baseQty, $costPerTransactionUnit / $factor);
            }

            $lockedOrder->forceFill(['stock_restored_at' => now()])->saveQuietly();
            $order->setAttribute('stock_restored_at', $lockedOrder->stock_restored_at);
            $order->syncOriginalAttribute('stock_restored_at');
        });
    }

    /**
     * Potong kembali stok order yang dipulihkan dari penghapusan. Hanya berlaku bila stoknya
     * pernah dikembalikan (`stock_restored_at` terisi).
     *
     * @throws \RuntimeException Bila stok tidak lagi mencukupi.
     */
    public function deductForRestoredOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::withTrashed()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder || $lockedOrder->stock_restored_at === null) {
                return;
            }

            foreach ($lockedOrder->orderDetails()->orderBy('product_id')->get() as $detail) {
                $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
                $baseQty = (int) $detail->quantity * max(1, (int) ($detail->conversion_factor ?? 1));

                if (! $product || $baseQty <= 0) {
                    continue;
                }

                $this->fifoStockService->consumeFifoLayers($product, $baseQty);
                $product->decrement('stock_quantity', $baseQty);
                $this->stockMovements->record($product, StockMovement::TYPE_RESTORE, -$baseQty, $lockedOrder, $lockedOrder->order_number, $lockedOrder->user_id ? (int) $lockedOrder->user_id : null);
            }

            $lockedOrder->forceFill(['stock_restored_at' => null])->saveQuietly();
            $order->setAttribute('stock_restored_at', null);
            $order->syncOriginalAttribute('stock_restored_at');
        });
    }
}
