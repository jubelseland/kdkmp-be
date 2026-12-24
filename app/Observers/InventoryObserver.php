<?php

namespace App\Observers;

use App\Helpers\NumberGenerator;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\Store;
use App\Services\AutoJournalService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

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
        // Journal creation will be handled by InventoryItemObserver after items are created
        // This ensures items are available when calculating total
    }

    /**
     * Handle the Inventory "updated" event.
     */
    public function updated(Inventory $inventory): void
    {
        // Skip if adjustment type
        if ($inventory->type === 'adjustment') {
            return;
        }

        // Check if fields that affect journal were changed
        $relevantFields = ['type', 'source', 'source_note', 'total', 'store_id', 'payment_method_type', 'purchased_at'];
        $hasRelevantChanges = false;

        foreach ($relevantFields as $field) {
            if ($inventory->isDirty($field)) {
                $hasRelevantChanges = true;
                break;
            }
        }

        if (! $hasRelevantChanges) {
            return;
        }

        // Jurnal yang sedang berlaku adalah yang terbaru; yang lebih lama sudah dibalik pada koreksi sebelumnya.
        $existingJournal = JournalEntry::where('reference_type', Inventory::class)
            ->where('reference_id', $inventory->id)
            ->whereNull('reversal_of_id')
            ->latest('id')
            ->first();

        // If journal exists and inventory was edited, create reversal + new journal
        if ($existingJournal) {
            // Check if journal is already posted
            if ($existingJournal->status === 'posted') {
                Log::warning("InventoryObserver: Cannot edit inventory #{$inventory->id} - journal already posted. Journal: {$existingJournal->journal_number}");

                return;
            }

            // Create reversal journal for the old journal (using existing journal details)
            // The reversal will use the existing journal as reference
            $reversalJournal = AutoJournalService::reverseFromInventory($inventory, $existingJournal);
            if ($reversalJournal) {
                Log::info("InventoryObserver: Reversal journal created for edited inventory #{$inventory->id}: {$reversalJournal->journal_number}");
            }

            // Create new journal with updated data (force create to bypass duplicate check)
            $newJournal = AutoJournalService::createFromInventory($inventory, forceCreate: true);
            if ($newJournal) {
                Log::info("InventoryObserver: New journal created for edited inventory #{$inventory->id}: {$newJournal->journal_number}");
            } else {
                Log::error("InventoryObserver: Failed to create new journal for edited inventory #{$inventory->id}");
            }
        } else {
            // No existing journal, create new one if total > 0
            if ($inventory->total > 0) {
                $journal = AutoJournalService::createFromInventory($inventory);
                if ($journal) {
                    Log::info("InventoryObserver: Auto journal created successfully for inventory #{$inventory->id}: {$journal->journal_number}");
                } else {
                    Log::error("InventoryObserver: Failed to create auto journal for inventory #{$inventory->id}");
                }
            }
        }
    }

    /**
     * Handle the Inventory "deleted" event.
     */
    public function deleted(Inventory $inventory): void
    {
        // Create reversal journal entry if journal exists
        if ($inventory->total > 0 && $inventory->type !== 'adjustment') {
            $reversalJournal = AutoJournalService::reverseFromInventory($inventory);
            if ($reversalJournal) {
                Log::info("InventoryObserver: Reversal journal created for deleted inventory #{$inventory->id}: {$reversalJournal->journal_number}");
            }
        }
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
