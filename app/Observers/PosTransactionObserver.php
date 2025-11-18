<?php

namespace App\Observers;

use App\Models\PosTransaction;
use Illuminate\Support\Facades\Auth;

class PosTransactionObserver
{
    /**
     * Handle the PosTransaction "creating" event.
     */
    public function creating(PosTransaction $transaction): void
    {
        // Auto-generate transaction number if missing: POS-YYYYMMDD-XXXX
        if (empty($transaction->transaction_number)) {
            $datePart = now()->format('Ymd');
            $prefix = 'POS-' . $datePart . '-';

            $sequence = (int) PosTransaction::whereDate('created_at', today())->count() + 1;
            $attempts = 0;
            do {
                $seqPart = str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
                $candidate = $prefix . $seqPart;
                $exists = PosTransaction::where('transaction_number', $candidate)->withTrashed()->exists();
                if (! $exists) {
                    $transaction->transaction_number = $candidate;
                    break;
                }
                $sequence++;
                $attempts++;
            } while ($attempts < 25);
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
        // No external posting (cash ledger/journal) per request.
        // Keep this hook reserved for future internal side-effects if needed.
    }

    /**
     * Handle the PosTransaction "updated" event.
     */
    public function updated(PosTransaction $transaction): void
    {
        // Do not post or reverse to external systems.
    }

    /**
     * Handle the PosTransaction "deleted" event.
     */
    public function deleted(PosTransaction $transaction): void
    {
        foreach ($transaction->details as $item) {
            if ($item->product) {
                $item->product->increment('stock_quantity', $item->quantity);
            }
        }
    }

    /**
     * Handle the PosTransaction "restored" event.
     */
    public function restored(PosTransaction $transaction): void
    {
        foreach ($transaction->details as $item) {
            if ($item->product) {
                $item->product->decrement('stock_quantity', $item->quantity);
            }
        }

    }

    /**
     * Handle the PosTransaction "force deleted" event.
     */
    public function forceDeleted(PosTransaction $transaction): void
    {
        if (!$transaction->trashed()) {
            foreach ($transaction->details as $item) {
                if ($item->product) {
                    $item->product->increment('stock_quantity', $item->quantity);
                }
            }
        }
    }
}