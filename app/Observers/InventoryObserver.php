<?php

namespace App\Observers;

use App\Models\Inventory;
use App\Models\Store;
use App\Helpers\NumberGenerator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryObserver
{
    /**
     * Handle the Inventory "creating" event.
     */
    public function creating(Inventory $inventory): void
    {
        // Ensure cooperative_id is set based on the selected store
        if (empty($inventory->cooperative_id) && $inventory->store_id) {
            $store = Store::find($inventory->store_id);
            if ($store) {
                $inventory->cooperative_id = $store->cooperative_id;
            }
        }

        // Auto-generate reference number jika kosong
        if (empty($inventory->reference_number) && $inventory->cooperative_id && $inventory->type) {
            $inventory->reference_number = NumberGenerator::generateInventoryNumber(
                $inventory->type,
                $inventory->cooperative_id
            );
        }

        // Set created_by jika kosong
        if (empty($inventory->created_by) && Auth::check()) {
            $inventory->created_by = Auth::id();
        }
    }

    /**
     * Handle the Inventory "created" event.
     */
    public function created(Inventory $inventory): void
    {
        // Stock adjustment now handled by InventoryItemObserver.
    }

    /**
     * Handle the Inventory "updated" event.
     */
    public function updated(Inventory $inventory): void
    {
        //
    }

    /**
     * Handle the Inventory "deleted" event.
     */
    public function deleted(Inventory $inventory): void
    {
        //
    }

    /**
     * Handle the Inventory "restored" event.
     */
    public function restored(Inventory $inventory): void
    {
        //
    }

    /**
     * Handle the Inventory "force deleted" event.
     */
    public function forceDeleted(Inventory $inventory): void
    {
        //
    }
}
