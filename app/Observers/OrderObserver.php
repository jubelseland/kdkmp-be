<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\CashLedgerService;

class OrderObserver
{
    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order): void
    {
        // Post to cash ledger if order is immediately completed
        if ($order->status === 'completed') {
            CashLedgerService::post('order', $order);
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

            // Post to cash ledger when order is completed
            if ($newStatus === 'completed' && $oldStatus !== 'completed') {
                CashLedgerService::post('order', $order);
            }

            // Reverse ledger if order is cancelled after being completed
            if ($newStatus === 'cancelled' && $oldStatus === 'completed') {
                CashLedgerService::reverse('order', $order);
            }
        }
    }

    /**
     * Handle the Order "deleted" event.
     */
    public function deleted(Order $order): void
    {
        // Reverse ledger entry if order was completed
        if ($order->status === 'completed') {
            CashLedgerService::reverse('order', $order);
        }
    }
}

