<?php

namespace App\Observers;

use App\Helpers\NumberGenerator;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\MemberCreditService;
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
            $transaction->transaction_number = NumberGenerator::generatePosTransactionNumber(
                (int) $transaction->cooperative_id,
            );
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
        if (! $transaction->isDirty('status')) {
            return;
        }

        $oldStatus = $transaction->getOriginal('status');
        $newStatus = $transaction->status;

        if ($newStatus === 'completed' && $oldStatus !== 'completed') {
            // Kembali aktif (mis. restore setelah hapus): konsumsi lagi stok yang sebelumnya dikembalikan.
            $this->consumeRestoredStock($transaction);

            AutoJournalService::deletePosReversalJournals($transaction);

            app(MemberCreditService::class)->reopenAfterRestore($transaction);

            $journal = AutoJournalService::createFromPosTransaction($transaction);
            if ($journal) {
                Log::info("PosTransactionObserver: Auto journal created successfully for POS transaction #{$transaction->id}: {$journal->journal_number}");
            } else {
                Log::error("PosTransactionObserver: Failed to create auto journal for POS transaction #{$transaction->id}");
            }

            return;
        }

        if (in_array($newStatus, ['cancelled', 'refunded'], true) && $oldStatus === 'completed') {
            // Idempotent: stok dan jurnal hanya diproses sekali per transaksi.
            $this->restoreStockOnce($transaction, fromStatusTransition: true);

            // Belanja kredit: tagihan dibatalkan, sisa limit kembali, kelebihan bayar dikembalikan.
            $this->cancelReceivable($transaction);

            $reversalJournal = AutoJournalService::reverseFromPosTransaction($transaction);
            if ($reversalJournal) {
                Log::info("PosTransactionObserver: Reversal journal created successfully for POS transaction #{$transaction->id}: {$reversalJournal->journal_number}");
            } else {
                Log::warning("PosTransactionObserver: Failed to create reversal journal for POS transaction #{$transaction->id}");
            }
        }
    }

    /**
     * Handle the PosTransaction "deleting" event.
     *
     * Dijalankan sebelum baris (dan detailnya) benar-benar terhapus, termasuk untuk force delete.
     */
    public function deleting(PosTransaction $transaction): void
    {
        $this->restoreStockOnce($transaction);

        $this->cancelReceivable($transaction);

        $reversalJournal = AutoJournalService::reverseFromPosTransaction($transaction);
        if ($reversalJournal) {
            Log::info("PosTransactionObserver: Reversal journal created for deleted POS transaction #{$transaction->id}: {$reversalJournal->journal_number}");
        }
    }

    /**
     * Handle the PosTransaction "restored" event.
     */
    public function restored(PosTransaction $transaction): void
    {
        if ($transaction->status !== 'completed') {
            return;
        }

        $this->consumeRestoredStock($transaction);

        AutoJournalService::deletePosReversalJournals($transaction);

        app(MemberCreditService::class)->reopenAfterRestore($transaction);
    }

    private function cancelReceivable(PosTransaction $transaction): void
    {
        $actor = Auth::user();

        app(MemberCreditService::class)->handleSaleReversed(
            $transaction,
            $actor instanceof User ? $actor : null,
            $transaction->status === 'refunded' ? 'Belanja kredit diretur' : 'Transaksi kredit dibatalkan atau dihapus',
        );
    }

    /**
     * Kembalikan stok + lapisan FIFO tepat sekali untuk transaksi yang dibatalkan/diretur/dihapus.
     */
    private function restoreStockOnce(PosTransaction $transaction, bool $fromStatusTransition = false): void
    {
        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($transaction, $fifo, $fromStatusTransition): void {
            $locked = PosTransaction::withTrashed()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->stock_restored_at !== null) {
                return;
            }

            // Transaksi yang dibuat langsung dengan status batal/retur tidak pernah mengurangi stok.
            if (! $fromStatusTransition && $locked->status !== 'completed') {
                return;
            }

            $details = $locked->details()
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            foreach ($details as $item) {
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

            $locked->forceFill(['stock_restored_at' => now()])->saveQuietly();

            $transaction->setAttribute('stock_restored_at', $locked->stock_restored_at);
            $transaction->syncOriginalAttribute('stock_restored_at');
        });
    }

    /**
     * Konsumsi kembali stok + lapisan FIFO yang sebelumnya dikembalikan karena transaksi dihapus.
     */
    private function consumeRestoredStock(PosTransaction $transaction): void
    {
        $fifo = app(ProductFifoStockService::class);

        DB::transaction(function () use ($transaction, $fifo): void {
            $locked = PosTransaction::withTrashed()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->stock_restored_at === null) {
                return;
            }

            $details = $locked->details()
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            foreach ($details as $item) {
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

            $locked->forceFill(['stock_restored_at' => null])->saveQuietly();

            $transaction->setAttribute('stock_restored_at', null);
            $transaction->syncOriginalAttribute('stock_restored_at');
        });
    }

    private function detailCostToBaseUnit($detail, float $costPerTransactionUnit): float
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));

        return $costPerTransactionUnit / $factor;
    }
}
