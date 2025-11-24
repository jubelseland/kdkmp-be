<?php

namespace App\Observers;

use App\Models\Courier;
use App\Models\CourierWallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

class CourierObserver
{
    /**
     * Handle the Courier "created" event.
     */
    public function created(Courier $courier): void
    {
        // Auto-create wallet for new courier
        try {
            // Use firstOrCreate to prevent duplicate entry
            // This handles race condition if wallet is created multiple times
            $wallet = CourierWallet::firstOrCreate(
                ['courier_id' => $courier->id],
                [
                    'cooperative_id' => $courier->cooperative_id,
                    'balance' => 0,
                    'total_earned' => 0,
                    'total_withdrawn' => 0,
                ]
            );

            // Update cooperative_id jika wallet sudah ada tapi cooperative_id belum di-set
            if (!$wallet->wasRecentlyCreated && !$wallet->cooperative_id && $courier->cooperative_id) {
                $wallet->update(['cooperative_id' => $courier->cooperative_id]);
            }

            if ($wallet->wasRecentlyCreated) {
                Log::info("CourierObserver: Wallet created automatically for courier #{$courier->id} ({$courier->name})");
            } else {
                Log::info("CourierObserver: Wallet already exists for courier #{$courier->id}. Using existing wallet.");
            }
        } catch (UniqueConstraintViolationException $e) {
            // Jika terjadi duplicate entry (wallet sudah dibuat oleh process lain), ignore
            Log::info("CourierObserver: Wallet already exists for courier #{$courier->id}. This is normal if created concurrently.");
        } catch (\Exception $e) {
            Log::error("CourierObserver: Failed to create wallet for courier #{$courier->id}. Error: " . $e->getMessage());
            // Don't re-throw - let courier creation succeed even if wallet creation fails
            // Wallet can be created later via getOrCreateWallet() method
        }
    }

    /**
     * Handle the Courier "updated" event.
     */
    public function updated(Courier $courier): void
    {
        // Jika diperlukan logic untuk update courier
    }

    /**
     * Handle the Courier "deleted" event.
     */
    public function deleted(Courier $courier): void
    {
        // Wallet akan otomatis terhapus karena cascadeOnDelete di migration
        Log::info("CourierObserver: Courier #{$courier->id} deleted. Wallet will be deleted automatically due to cascade constraint.");
    }
}
