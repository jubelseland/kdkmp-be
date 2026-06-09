<?php

namespace App\Observers;

use App\Models\PosTransaction;
use App\Models\Product;
use App\Services\AutoJournalService;
use App\Services\ProductFifoStockService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PosTransactionObserver
{
    /**
     * Handle the PosTransaction "creating" event.
     */
    public function creating(PosTransaction $transaction): void
    {
        // Auto-generate transaction number if missing
        // Format: TRX{YYYYMMDD}{SEQUENCE} (e.g., TRX202601150001)
        // Unique per cooperative (database has composite unique: cooperative_id + transaction_number)
        if (empty($transaction->transaction_number)) {
            $today = now();
            $datePart = $today->format('Ymd');
            $prefix = 'TRX'.$datePart;

            // Get last transaction for today in this cooperative with lockForUpdate to prevent race conditions
            $lastTransaction = PosTransaction::where('cooperative_id', $transaction->cooperative_id)
                ->where('transaction_number', 'LIKE', $prefix.'%')
                ->orderBy('transaction_number', 'desc')
                ->lockForUpdate()
                ->first();

            if ($lastTransaction && preg_match('/(\d{4})$/', $lastTransaction->transaction_number, $matches)) {
                $sequence = intval($matches[1]) + 1;
            } else {
                $sequence = 1;
            }

            $transaction->transaction_number = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        }

        // Set transaction date to today if not provided
        if (empty($transaction->transaction_date)) {
            $transaction->transaction_date = now()->toDateString();
        }

        // Set cashier to current authenticated user if not set
        if (empty($transaction->cashier_id)) {
            $transaction->cashier_id = Auth::id();
        }
    }

    /**
     * Handle the PosTransaction "created" event.
     */
    public function created(PosTransaction $transaction): void
    {
        // Don't create journal here - details are created after transaction
        // Journal creation will be handled by PosTransactionDetailObserver
        // after all details are created
        if ($transaction->status === 'completed') {
            Log::info("PosTransactionObserver: POS transaction #{$transaction->id} created with status 'completed'. Journal will be created by PosTransactionDetailObserver.");
        }
    }

    /**
     * Handle the PosTransaction "updated" event.
     */
    public function updated(PosTransaction $transaction): void
    {
        // Check if status changed
        if ($transaction->isDirty('status')) {
            $oldStatus = $transaction->getOriginal('status');
            $newStatus = $transaction->status;

            if ($newStatus === 'completed' && $oldStatus !== 'completed') {
                // Transaction was completed - create journal
                $journal = AutoJournalService::createFromPosTransaction($transaction);
                if ($journal) {
                    Log::info("PosTransactionObserver: Auto journal created successfully for POS transaction #{$transaction->id}: {$journal->journal_number}");
                } else {
                    Log::error("PosTransactionObserver: Failed to create auto journal for POS transaction #{$transaction->id}");
                }
            } elseif (in_array($newStatus, ['cancelled', 'refunded']) && $oldStatus === 'completed') {
                $fifo = app(ProductFifoStockService::class);
                DB::transaction(function () use ($transaction, $fifo) {
                    foreach ($transaction->details as $item) {
                        $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                        if (! $product) {
                            continue;
                        }
                        $factor = max(1, (int) ($item->conversion_factor ?? 1));
                        $baseQty = (int) $item->quantity * $factor;
                        if ($baseQty <= 0) {
                            continue;
                        }
                        $product->increment('stock_quantity', $baseQty);
                        $fifo->restoreAfterSale(
                            $product,
                            $baseQty,
                            $this->detailCostToBaseUnit($item, (float) ($item->cost_price ?? $product->purchase_price ?? 0))
                        );
                    }
                });

                // Transaction was cancelled or refunded - create reversal journal
                $reversalJournal = AutoJournalService::reverseFromPosTransaction($transaction);
                if ($reversalJournal) {
                    Log::info("PosTransactionObserver: Reversal journal created successfully for POS transaction #{$transaction->id}: {$reversalJournal->journal_number}");
                } else {
                    Log::warning("PosTransactionObserver: Failed to create reversal journal for POS transaction #{$transaction->id}");
                }
            }
        }
    }

    /**
     * Handle the PosTransaction "deleted" event.
     */
    public function deleted(PosTransaction $transaction): void
    {
        $fifo = app(ProductFifoStockService::class);
        DB::transaction(function () use ($transaction, $fifo) {
            foreach ($transaction->details as $item) {
                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }
                $factor = max(1, (int) ($item->conversion_factor ?? 1));
                $baseQty = (int) $item->quantity * $factor;
                if ($baseQty <= 0) {
                    continue;
                }
                $product->increment('stock_quantity', $baseQty);
                $fifo->restoreAfterSale(
                    $product,
                    $baseQty,
                    $this->detailCostToBaseUnit($item, (float) ($item->cost_price ?? $product->purchase_price ?? 0))
                );
            }
        });

        // Create reversal journal entry if transaction was completed
        if ($transaction->status === 'completed') {
            $reversalJournal = AutoJournalService::reverseFromPosTransaction($transaction);
            if ($reversalJournal) {
                Log::info("PosTransactionObserver: Reversal journal created for deleted POS transaction #{$transaction->id}: {$reversalJournal->journal_number}");
            }
        }
    }

    /**
     * Handle the PosTransaction "restored" event.
     */
    public function restored(PosTransaction $transaction): void
    {
        $fifo = app(ProductFifoStockService::class);
        DB::transaction(function () use ($transaction, $fifo) {
            foreach ($transaction->details as $item) {
                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }
                $factor = max(1, (int) ($item->conversion_factor ?? 1));
                $baseQty = (int) $item->quantity * $factor;
                if ($baseQty <= 0) {
                    continue;
                }
                $fifo->consumeFifoLayers($product, $baseQty);
                $product->decrement('stock_quantity', $baseQty);
            }
        });
    }

    /**
     * Handle the PosTransaction "force deleted" event.
     */
    public function forceDeleted(PosTransaction $transaction): void
    {
        if (! $transaction->trashed()) {
            $fifo = app(ProductFifoStockService::class);
            DB::transaction(function () use ($transaction, $fifo) {
                foreach ($transaction->details as $item) {
                    $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                    if (! $product) {
                        continue;
                    }
                    $factor = max(1, (int) ($item->conversion_factor ?? 1));
                    $baseQty = (int) $item->quantity * $factor;
                    if ($baseQty <= 0) {
                        continue;
                    }
                    $product->increment('stock_quantity', $baseQty);
                    $fifo->restoreAfterSale(
                        $product,
                        $baseQty,
                        $this->detailCostToBaseUnit($item, (float) ($item->cost_price ?? $product->purchase_price ?? 0))
                    );
                }
            });
        }
    }

    private function detailCostToBaseUnit($detail, float $costPerTransactionUnit): float
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));

        return $costPerTransactionUnit / $factor;
    }
}
