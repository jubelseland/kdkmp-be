<?php

namespace App\Observers;

use App\Exceptions\OrderOperationException;
use App\Models\Courier;
use App\Models\DeliverySetting;
use App\Models\Order;
use App\Models\StockMovement;
use App\Services\AutoJournalService;
use App\Services\CourierAutoAssignService;
use App\Services\NotificationService;
use App\Services\OrderInventoryService;
use App\Services\SavingBalancePaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderObserver
{
    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order): void
    {
        if ($order->status === 'completed') {
            // Create auto journal entry
            $journal = AutoJournalService::createFromOrder($order);
            if ($journal) {
                Log::info("OrderObserver: Auto journal created successfully for order #{$order->id}: {$journal->journal_number}");
            } else {
                Log::error("OrderObserver: Failed to create auto journal for order #{$order->id}");
            }
        }
    }

    /**
     * Handle the Order "updated" event.
     */
    public function updated(Order $order): void
    {
        // Check if status changed
        if ($order->isDirty('status')) {
            $newStatus = $order->status;
            $oldStatus = $order->getOriginal('status');

            // Increment courier total_deliveries when order is delivered
            // Only for delivery orders that have a courier assigned
            // We only increment when status becomes 'delivered' (not 'completed' to avoid double counting)
            if (
                $newStatus === 'delivered'
                && $oldStatus !== 'delivered'
                && $order->delivery_type === 'delivery'
                && $order->courier_id
            ) {

                $courier = Courier::find($order->courier_id);
                if ($courier) {
                    $courier->increment('total_deliveries');
                }
            }

            // Send notification to member when order is confirmed (status becomes 'processed')
            if ($newStatus === 'processed' && $oldStatus !== 'processed') {
                NotificationService::notifyMemberOrderConfirmed($order);

                // Try auto assign driver (feature-flagged per cooperative delivery setting).
                // If no candidate or feature disabled, order remains manual assign as usual.
                try {
                    app(CourierAutoAssignService::class)->autoAssign($order);
                } catch (\Throwable $e) {
                    Log::error("OrderObserver: Failed auto assign courier for order #{$order->id}. Error: ".$e->getMessage());
                }
            }

            // Send notification to member when order is delivered
            if ($newStatus === 'delivered' && $oldStatus !== 'delivered') {
                NotificationService::notifyMemberOrderDelivered($order);
            }

            if ($newStatus === 'completed' && $oldStatus !== 'completed') {
                // Create auto journal entry
                $journal = AutoJournalService::createFromOrder($order);
                if ($journal) {
                    Log::info("OrderObserver: Auto journal created successfully for order #{$order->id}: {$journal->journal_number}");
                } else {
                    Log::error("OrderObserver: Failed to create auto journal for order #{$order->id}");
                }

                // Auto-transfer delivery fee to courier wallet when order is completed
                // Only for delivery orders that have a courier assigned
                // Now with profit sharing support
                if ($order->delivery_type === 'delivery' && $order->courier_id && $order->delivery_fee > 0) {
                    $courier = Courier::find($order->courier_id);
                    if ($courier) {
                        $wallet = $courier->getOrCreateWallet();

                        // Duplicate credit protection: check if already credited
                        if ($wallet->hasCreditForReference('order', $order->id)) {
                            Log::warning("OrderObserver: Delivery fee for order #{$order->id} already credited to courier #{$courier->id}. Skipping duplicate credit.");
                        } else {
                            // Get delivery setting untuk profit sharing
                            $deliverySetting = DeliverySetting::where('cooperative_id', $order->cooperative_id)
                                ->where('is_active', true)
                                ->first();

                            // Calculate courier share based on percentage
                            $courierSharePercentage = $deliverySetting ? (float) $deliverySetting->courier_share_percentage : 100.00;
                            $courierShare = ($order->delivery_fee * $courierSharePercentage) / 100;

                            // Credit courier share to wallet (only if > 0)
                            if ($courierShare > 0) {
                                try {
                                    $transaction = $wallet->credit(
                                        $courierShare,
                                        'order',
                                        $order->id,
                                        "Ongkir pesanan #{$order->order_number} ({$courierSharePercentage}%)"
                                    );

                                    if ($transaction) {
                                        Log::info('OrderObserver: Courier share Rp '.number_format($courierShare, 0, ',', '.')." ({$courierSharePercentage}% dari Rp ".number_format($order->delivery_fee, 0, ',', '.').") credited to courier #{$courier->id} wallet for order #{$order->id} (Transaction ID: {$transaction->id})");
                                    } else {
                                        Log::error("OrderObserver: Failed to create transaction record for delivery fee credit. Order #{$order->id}, Courier #{$courier->id}");
                                    }
                                } catch (\Exception $e) {
                                    Log::error("OrderObserver: Error crediting delivery fee to courier wallet. Order #{$order->id}, Courier #{$courier->id}. Error: ".$e->getMessage());
                                }
                            }
                        }
                    }
                }
            }

            // Pesanan yang dibayar dengan saldo simpanan: saldo kembali ke rekening asal, dari status mana pun
            // (dibayar langsung di checkout, jadi bisa batal sejak status confirmed). Idempotent.
            if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                app(SavingBalancePaymentService::class)->refund($order, "Pengembalian pesanan {$order->order_number} dibatalkan");
            }

            if ($newStatus === 'cancelled' && in_array($oldStatus, ['processed', 'on_delivery', 'delivered', 'completed'], true)) {
                // Idempotent: no-op jika stok order sudah dikembalikan (mis. oleh API cancel).
                app(OrderInventoryService::class)->restoreForOrder($order);

                // Create reversal journal entry
                $reversalJournal = AutoJournalService::reverseFromOrder($order);
                if ($reversalJournal) {
                    Log::info("OrderObserver: Reversal journal created successfully for order #{$order->id}: {$reversalJournal->journal_number}");
                } else {
                    Log::warning("OrderObserver: Failed to create reversal journal for order #{$order->id}");
                }
            }
        }
    }

    /**
     * Handle the Order "deleting" event.
     *
     * Stok dipotong sejak checkout, jadi dikembalikan untuk status apa pun selain dibatalkan (sudah
     * dikembalikan saat pembatalan). Dijalankan sebelum baris dihapus karena force delete menghapus detail.
     */
    public function deleting(Order $order): void
    {
        // VA yang masih aktif tetap bisa dibayar anggota; menghapus pesanannya membuat uang masuk tanpa pesanan.
        if ($order->hasLiveVirtualAccount()) {
            throw OrderOperationException::unprocessable(
                'Pesanan tidak bisa dihapus karena Virtual Account-nya masih aktif.',
                'order.cannot_delete',
            );
        }

        // Force delete atas pesanan yang sudah di-soft delete: sudah diproses pada penghapusan pertama.
        if ($order->trashed() || $order->status === 'cancelled') {
            return;
        }

        app(OrderInventoryService::class)->restoreForOrder($order, StockMovement::TYPE_DELETE);

        app(SavingBalancePaymentService::class)->refund($order, "Pengembalian pesanan {$order->order_number} dihapus");

        // Hanya pesanan selesai yang punya jurnal penjualan.
        if ($order->status === 'completed') {
            $reversalJournal = AutoJournalService::reverseFromOrder($order);
            if ($reversalJournal) {
                Log::info("OrderObserver: Reversal journal created for deleted order #{$order->id}: {$reversalJournal->journal_number}");
            }
        }
    }

    /**
     * Handle the Order "restoring" event.
     *
     * Memotong lagi stok dan saldo simpanan yang dikembalikan saat penghapusan; gagal (stok habis atau saldo anggota
     * tidak cukup) membatalkan seluruh pemulihan.
     */
    public function restoring(Order $order): void
    {
        if ($order->status !== 'cancelled') {
            DB::transaction(function () use ($order): void {
                app(OrderInventoryService::class)->deductForRestoredOrder($order);
                app(SavingBalancePaymentService::class)->reapply($order, "Pembayaran ulang pesanan {$order->order_number} dipulihkan");
            });
        }
    }
}
