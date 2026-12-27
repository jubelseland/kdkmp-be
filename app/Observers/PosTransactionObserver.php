<?php

namespace App\Observers;

use App\Helpers\NumberGenerator;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\Consignment\ConsignmentSaleService;
use App\Services\MemberCreditService;
use App\Services\ProductFifoStockService;
use App\Services\SavingBalancePaymentService;
use App\Services\StockMovementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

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
     * Handle the PosTransaction "updating" event.
     *
     * Transaksi yang dibatalkan atau diretur lalu diaktifkan lagi harus bisa dibayar ulang dengan saldo simpanan
     * anggota; bila tidak cukup, perubahan status ditolak sebelum tersimpan.
     */
    public function updating(PosTransaction $transaction): void
    {
        if ($transaction->isDirty('status') && $transaction->status === 'completed' && $transaction->getOriginal('status') !== 'completed') {
            app(SavingBalancePaymentService::class)->assertCanReapply($transaction);
            app(MemberCreditService::class)->assertCanReopen($transaction);
        }

        // Diperiksa sebelum tersimpan, supaya stok dan jurnal tidak terlanjur dibalik.
        if ($transaction->isDirty('status') && in_array($transaction->status, ['cancelled', 'refunded'], true) && $transaction->getOriginal('status') === 'completed') {
            app(MemberCreditService::class)->assertSaleNotWrittenOff($transaction);
        }
    }

    /**
     * Handle the PosTransaction "restoring" event.
     *
     * Saldo anggota diperiksa sebelum pemulihan disimpan, supaya transaksi tidak hidup lagi tanpa pembayaran.
     */
    public function restoring(PosTransaction $transaction): void
    {
        if ($transaction->status === 'completed') {
            app(SavingBalancePaymentService::class)->assertCanReapply($transaction);
            app(MemberCreditService::class)->assertCanReopen($transaction);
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
                // Kembali aktif (mis. dipulihkan): tagihan belanja kredit yang dibatalkan dibuka lagi.
                app(MemberCreditService::class)->reopenAfterRestore($transaction);
                app(SavingBalancePaymentService::class)->reapply($transaction, "Pembayaran ulang transaksi POS {$transaction->transaction_number} diaktifkan kembali");
                DB::transaction(fn () => app(ConsignmentSaleService::class)->reapply($transaction));

                // Transaction was completed - create journal
                $journal = AutoJournalService::createFromPosTransaction($transaction);
                if ($journal) {
                    Log::info("PosTransactionObserver: Auto journal created successfully for POS transaction #{$transaction->id}: {$journal->journal_number}");
                } else {
                    Log::error("PosTransactionObserver: Failed to create auto journal for POS transaction #{$transaction->id}");
                }
            } elseif (in_array($newStatus, ['cancelled', 'refunded']) && $oldStatus === 'completed') {
                $fifo = app(ProductFifoStockService::class);
                $movementType = $newStatus === 'refunded' ? StockMovement::TYPE_RETURN : StockMovement::TYPE_CANCEL;
                DB::transaction(function () use ($transaction, $fifo, $movementType) {
                    $consignedIds = app(ConsignmentSaleService::class)->reverse($transaction, $movementType);

                    foreach ($transaction->details->whereNotIn('product_id', $consignedIds) as $item) {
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
                        $this->recordMovement($product, $movementType, $baseQty, $transaction);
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

                $this->cancelReceivable($transaction);
                $this->refundSavingBalance($transaction, $newStatus === 'refunded' ? 'diretur' : 'dibatalkan');
            }
        }
    }

    /**
     * Handle the PosTransaction "deleting" event.
     *
     * Hanya transaksi selesai yang masih memegang stok: retur dan pembatalan sudah mengembalikannya.
     * Dijalankan sebelum baris dihapus karena force delete ikut menghapus detail lewat cascade.
     */
    public function deleting(PosTransaction $transaction): void
    {
        if ($transaction->isForceDeleting() && app(ConsignmentSaleService::class)->hasConsignedGoods($transaction)) {
            throw new RuntimeException("Transaksi {$transaction->transaction_number} memuat barang titipan anggota, jadi tidak bisa dihapus permanen.");
        }

        // Force delete atas data yang sudah di-soft delete: stok sudah dikembalikan saat penghapusan pertama.
        if ($transaction->status !== 'completed' || $transaction->trashed()) {
            return;
        }

        app(MemberCreditService::class)->assertSaleNotWrittenOff($transaction);

        $fifo = app(ProductFifoStockService::class);
        DB::transaction(function () use ($transaction, $fifo) {
            $consignedIds = app(ConsignmentSaleService::class)->reverse($transaction, StockMovement::TYPE_DELETE);

            foreach ($transaction->details->whereNotIn('product_id', $consignedIds) as $item) {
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
                $this->recordMovement($product, StockMovement::TYPE_DELETE, $baseQty, $transaction);
                $fifo->restoreAfterSale(
                    $product,
                    $baseQty,
                    $this->detailCostToBaseUnit($item, (float) ($item->cost_price ?? $product->purchase_price ?? 0))
                );
            }
        });

        $reversalJournal = AutoJournalService::reverseFromPosTransaction($transaction);
        if ($reversalJournal) {
            Log::info("PosTransactionObserver: Reversal journal created for deleted POS transaction #{$transaction->id}: {$reversalJournal->journal_number}");
        }

        $this->cancelReceivable($transaction);
        $this->refundSavingBalance($transaction, 'dihapus');
    }

    /**
     * Handle the PosTransaction "restored" event.
     */
    public function restored(PosTransaction $transaction): void
    {
        if ($transaction->status !== 'completed') {
            return;
        }

        $fifo = app(ProductFifoStockService::class);
        DB::transaction(function () use ($transaction, $fifo) {
            $consignedIds = app(ConsignmentSaleService::class)->reapply($transaction);

            foreach ($transaction->details->whereNotIn('product_id', $consignedIds) as $item) {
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
                $this->recordMovement($product, StockMovement::TYPE_RESTORE, -$baseQty, $transaction);
            }
        });

        app(MemberCreditService::class)->reopenAfterRestore($transaction);
        app(SavingBalancePaymentService::class)->reapply($transaction, "Pembayaran ulang transaksi POS {$transaction->transaction_number} dipulihkan");

        // Jurnal penjualannya sudah dibalik saat dihapus, jadi dibukukan lagi. Kegagalan masuk daftar jurnal gagal.
        AutoJournalService::createFromPosTransaction($transaction);
    }

    /** Belanja yang dibayar dengan saldo simpanan: saldo kembali ke rekening asal. Idempotent. */
    private function refundSavingBalance(PosTransaction $transaction, string $outcome): void
    {
        app(SavingBalancePaymentService::class)->refund($transaction, "Pengembalian transaksi POS {$transaction->transaction_number} {$outcome}");
    }

    private function recordMovement(Product $product, string $type, int $delta, PosTransaction $transaction): void
    {
        $actor = Auth::user();

        app(StockMovementService::class)->record(
            $product,
            $type,
            $delta,
            $transaction,
            $transaction->transaction_number,
            $actor instanceof User ? $actor : ($transaction->cashier_id ? (int) $transaction->cashier_id : null),
        );
    }

    /** Belanja kredit yang diretur, dibatalkan, atau dihapus: tagihannya ikut dibatalkan dan kelebihan bayar dikembalikan. */
    private function cancelReceivable(PosTransaction $transaction): void
    {
        $actor = Auth::user();

        app(MemberCreditService::class)->handleSaleReversed(
            $transaction,
            $actor instanceof User ? $actor : null,
            $transaction->status === 'refunded' ? 'Belanja kredit diretur' : 'Transaksi kredit dibatalkan atau dihapus',
        );
    }

    private function detailCostToBaseUnit($detail, float $costPerTransactionUnit): float
    {
        $factor = max(1, (int) ($detail->conversion_factor ?? 1));

        return $costPerTransactionUnit / $factor;
    }
}
