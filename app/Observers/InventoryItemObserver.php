<?php

namespace App\Observers;

use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\StockMovement;
use App\Services\AutoJournalService;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryItemObserver
{
    /**
     * Handle the InventoryItem "created" event.
     */
    public function created(InventoryItem $inventoryItem): void
    {
        $this->applyStockChange($inventoryItem, $this->resolveDeltaForType($inventoryItem), false, 'created');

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
            $this->applyStockChange($inventoryItem, $delta, false, 'updated');
        }
    }

    /**
     * Handle the InventoryItem "deleted" event.
     */
    public function deleted(InventoryItem $inventoryItem): void
    {
        $delta = $this->resolveDeltaForDeletion($inventoryItem);

        if ($delta === 0) {
            return;
        }

        $skipInboundShrinkFifo = false;
        if ($inventoryItem->inventory?->type === 'in') {
            app(ProductFifoStockService::class)->deleteLayersForInventoryItem(
                (int) $inventoryItem->id,
                $inventoryItem->product_id ? (int) $inventoryItem->product_id : null
            );
            $skipInboundShrinkFifo = true;
        }

        $this->applyStockChange($inventoryItem, $delta, $skipInboundShrinkFifo, 'deleted');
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
        $this->deleted($inventoryItem);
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
    protected function applyStockChange(InventoryItem $inventoryItem, int $delta, bool $skipInboundShrinkFifo = false, string $context = 'created'): void
    {
        if ($delta === 0 || ! $inventoryItem->product) {
            return;
        }

        $product = $inventoryItem->product;
        $inventory = $inventoryItem->inventory;

        DB::transaction(function () use ($product, $delta, $inventory, $inventoryItem, $skipInboundShrinkFifo, $context) {
            $product->refresh();
            $currentStock = (int) ($product->stock_quantity ?? 0);
            $newStock = max(0, $currentStock + $delta);

            $fifo = app(ProductFifoStockService::class);

            if ($inventory && $inventory->type === 'adjustment') {
                // Adjustment di sini bermakna "set stok akhir" (delta = target - stok sekarang).
                // Untuk menjaga konsistensi FIFO:
                // - delta < 0: stok turun → konsumsi lapisan FIFO (shrink/write-off)
                // - delta > 0: stok naik → tambah lapisan baru dengan unit cost (found stock/correction)
                if ($delta < 0) {
                    $alloc = $fifo->consumeFifoLayers($product, abs($delta));
                    $inventoryItem->forceFill([
                        'cost_price' => $alloc['weighted_unit_cost'],
                    ])->saveQuietly();
                } elseif ($delta > 0) {
                    $unit = (float) ($inventoryItem->cost_price ?? 0);
                    if ($unit <= 0) {
                        // Default: gunakan purchase_price rata-rata yang ada saat ini agar tidak membuat layer 0.
                        $unit = (float) ($product->purchase_price ?? 0);
                    }

                    $fifo->restoreAfterSale($product, $delta, $unit);
                }
            }

            if ($inventory && $inventory->type === 'out' && $delta < 0) {
                $alloc = $fifo->consumeFifoLayers($product, abs($delta));
                $this->applyFifoCostToOutboundItem($inventoryItem, abs($delta), (float) $alloc['total_cost']);
            }

            if ($inventory && $inventory->type === 'out' && $delta > 0) {
                $unit = (float) ($inventoryItem->cost_price ?? 0);
                $fifo->restoreAfterSale($product, $delta, $unit);
            }

            if ($inventory && $inventory->type === 'in' && $delta < 0 && ! $skipInboundShrinkFifo) {
                $fifo->consumeLifoLayers($product, abs($delta));
            }

            $updateData = [
                'stock_quantity' => $newStock,
            ];

            $product->forceFill($updateData)->save();

            if ($inventory && $inventory->type === 'in' && $delta > 0) {
                $fifo->addInboundFromInventoryItem($inventoryItem, $delta);
            }

            // Selisih nyata (stok tidak pernah di bawah 0), bukan delta yang diminta.
            app(StockMovementService::class)->record(
                $product,
                $context === 'deleted' ? StockMovement::TYPE_DELETE : (string) ($inventory?->type ?? StockMovement::TYPE_ADJUSTMENT),
                $newStock - $currentStock,
                $inventory,
                $inventory?->reference_number,
                null,
                match ($context) {
                    'updated' => 'Koreksi jumlah pada dokumen',
                    'deleted' => 'Baris dokumen dihapus',
                    default => null,
                },
            );
        });
    }

    /**
     * Harga barang keluar mengikuti lapisan FIFO yang benar-benar terpakai, bukan harga di form,
     * agar nilai jurnal sama dengan penurunan persediaan.
     */
    protected function applyFifoCostToOutboundItem(InventoryItem $inventoryItem, int $consumed, float $consumedCost): void
    {
        $quantity = (int) $inventoryItem->quantity;
        $previousCost = max(0, $quantity - $consumed) * (float) $inventoryItem->cost_price;

        $inventoryItem->forceFill([
            'cost_price' => round(($previousCost + $consumedCost) / max(1, $quantity), 2),
        ])->saveQuietly();

        $inventory = $inventoryItem->inventory;
        $inventory->forceFill([
            'total' => $inventory->inventoryItems()->get()->sum(fn (InventoryItem $item): float => (float) $item->cost_price * (int) $item->quantity),
        ])->saveQuietly();
    }

    /**
     * Trigger journal creation for inventory after items are added
     */
    protected function triggerJournalCreation(InventoryItem $inventoryItem): void
    {
        $inventory = $inventoryItem->inventory;

        if (! $inventory) {
            return;
        }

        // Baris disimpan satu per satu, jadi jurnal draft yang sudah ada ditulis ulang agar mencakup semua baris.
        $existingJournal = JournalEntry::where('reference_type', Inventory::class)
            ->where('reference_id', $inventory->id)
            ->whereNull('reversal_of_id')
            ->latest('id')
            ->first();

        if ($existingJournal && $existingJournal->status !== 'draft') {
            Log::warning("InventoryItemObserver: Journal {$existingJournal->journal_number} already posted, inventory #{$inventory->id} item not journaled.");

            return;
        }

        // Calculate total from all items
        $inventory->refresh();
        $total = $inventory->inventoryItems->sum(function ($item) use ($inventory) {
            $cost = (float) ($item->cost_price ?? 0);
            if ($cost <= 0) {
                return 0;
            }

            if ($inventory->type === 'adjustment') {
                $before = (int) ($item->stock ?? 0);
                $after = (int) ($item->quantity ?? 0);
                $deltaQty = abs($after - $before);

                return $cost * $deltaQty;
            }

            return $item->lineTotal();
        });

        // Total dokumen barang masuk mengikuti nota (jumlah nilai baris), apa pun isian formnya.
        if ($inventory->type === 'in' && $inventory->inventoryItems->contains(fn ($item) => $item->line_total !== null)
            && round((float) $inventory->total, 2) !== round((float) $total, 2)) {
            $inventory->forceFill(['total' => $total])->saveQuietly();
        }

        // Only create journal if total > 0
        if ($total > 0) {
            $journal = AutoJournalService::createFromInventory($inventory, replace: $existingJournal);
            if ($journal) {
                Log::info("InventoryItemObserver: Auto journal created successfully for inventory #{$inventory->id}: {$journal->journal_number}");
            } else {
                Log::error("InventoryItemObserver: Failed to create auto journal for inventory #{$inventory->id}");
            }
        }
    }
}
