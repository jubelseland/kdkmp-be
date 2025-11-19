<?php

namespace App\Observers;

use App\Models\InventoryItem;
use App\Services\AutoJournalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryItemObserver
{
    /**
     * Handle the InventoryItem "created" event.
     */
    public function created(InventoryItem $inventoryItem): void
    {
        $this->applyStockChange($inventoryItem, $this->resolveDeltaForType($inventoryItem));

        // Trigger journal creation after item is created
        $this->triggerJournalCreation($inventoryItem);
    }

    /**
     * Handle the InventoryItem "updated" event.
     */
    public function updated(InventoryItem $inventoryItem): void
    {
        $delta = $this->resolveDeltaForUpdate($inventoryItem);

        if ($delta !== 0) {
            $this->applyStockChange($inventoryItem, $delta);
        }
    }

    /**
     * Handle the InventoryItem "deleted" event.
     */
    public function deleted(InventoryItem $inventoryItem): void
    {
        $delta = $this->resolveDeltaForDeletion($inventoryItem);

        if ($delta !== 0) {
            $this->applyStockChange($inventoryItem, $delta);
        }
    }

    /**
     * Handle the InventoryItem "restored" event.
     */
    public function restored(InventoryItem $inventoryItem): void
    {
        //
    }

    /**
     * Handle the InventoryItem "force deleted" event.
     */
    public function forceDeleted(InventoryItem $inventoryItem): void
    {
        //
    }

    /**
     * Calculate stock delta when item is created.
     */
    protected function resolveDeltaForType(InventoryItem $inventoryItem): int
    {
        $quantity = (int) ($inventoryItem->quantity ?? 0);
        $type = $inventoryItem->inventory?->type;

        return match ($type) {
            'in' => $quantity,
            'out' => -$quantity,
            'adjustment' => $quantity - (int) ($inventoryItem->product?->stock_quantity ?? 0),
            default => 0,
        };
    }

    /**
     * Calculate stock delta when item quantity is updated.
     */
    protected function resolveDeltaForUpdate(InventoryItem $inventoryItem): int
    {
        $originalQuantity = (int) $inventoryItem->getOriginal('quantity');
        $newQuantity = (int) ($inventoryItem->quantity ?? 0);
        $difference = $newQuantity - $originalQuantity;

        $type = $inventoryItem->inventory?->type;

        return match ($type) {
            'in' => $difference,
            'out' => -$difference,
            'adjustment' => $difference,
            default => 0,
        };
    }

    /**
     * Calculate stock delta when item is deleted.
     */
    protected function resolveDeltaForDeletion(InventoryItem $inventoryItem): int
    {
        $quantity = (int) ($inventoryItem->quantity ?? 0);
        $type = $inventoryItem->inventory?->type;

        return match ($type) {
            'in' => -$quantity,
            'out' => $quantity,
            'adjustment' => 0,
            default => 0,
        };
    }

    /**
     * Apply stock delta to related product safely.
     */
    protected function applyStockChange(InventoryItem $inventoryItem, int $delta): void
    {
        if ($delta === 0 || !$inventoryItem->product) {
            return;
        }

        $product = $inventoryItem->product;
        $inventory = $inventoryItem->inventory;

        DB::transaction(function () use ($product, $delta, $inventory, $inventoryItem) {
            $product->refresh();
            $currentStock = (int) ($product->stock_quantity ?? 0);
            $newStock = max(0, $currentStock + $delta);

            $updateData = [
                'stock_quantity' => $newStock,
            ];

            // Update purchase_price dengan harga terakhir saat stock masuk (type 'in')
            // Ini akan menjadi referensi untuk transaksi inventory berikutnya
            if ($inventory && $inventory->type === 'in' && $inventoryItem->cost_price > 0) {
                $updateData['purchase_price'] = $inventoryItem->cost_price;
            }

            $product->forceFill($updateData)->save();
        });
    }

    /**
     * Trigger journal creation for inventory after items are added
     */
    protected function triggerJournalCreation(InventoryItem $inventoryItem): void
    {
        $inventory = $inventoryItem->inventory;

        if (!$inventory) {
            return;
        }

        // Skip adjustment type
        if ($inventory->type === 'adjustment') {
            return;
        }

        // Check if journal already exists
        $existingJournal = \App\Models\JournalEntry::where('reference_type', \App\Models\Inventory::class)
            ->where('reference_id', $inventory->id)
            ->first();

        if ($existingJournal) {
            return;
        }

        // Calculate total from all items
        $inventory->refresh();
        $total = $inventory->inventoryItems->sum(function ($item) {
            return ($item->cost_price ?? 0) * ($item->quantity ?? 0);
        });

        // Only create journal if total > 0
        if ($total > 0) {
            $journal = AutoJournalService::createFromInventory($inventory);
            if ($journal) {
                Log::info("InventoryItemObserver: Auto journal created successfully for inventory #{$inventory->id}: {$journal->journal_number}");
            } else {
                Log::error("InventoryItemObserver: Failed to create auto journal for inventory #{$inventory->id}");
            }
        }
    }
}
