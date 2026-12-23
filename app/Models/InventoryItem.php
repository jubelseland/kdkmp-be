<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class InventoryItem extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'inventory_id',
        'product_id',
        'product_unit_id',
        'unit_label',
        'unit_conversion_factor',
        'unit_quantity',
        'unit_cost_price',
        'line_total',
        'cost_price',
        'stock',
        'quantity',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'cost_price' => 'decimal:2',
        'unit_cost_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'unit_conversion_factor' => 'integer',
        'unit_quantity' => 'integer',
        'stock' => 'integer',
        'quantity' => 'integer',
    ];

    /**
     * Barang masuk dalam satuan beli: jumlah dan harga dasar dihitung dari isian nota (jumlah × harga per satuan),
     * dengan isi satuan diambil dari server dan disimpan sebagai salinan agar catatan lama tidak berubah.
     */
    protected static function booted(): void
    {
        static::saving(function (InventoryItem $item): void {
            if (! $item->unit_quantity || $item->unit_quantity < 1) {
                return;
            }

            // Isi satuan hanya dibaca ulang saat satuan berganti; mengubah isi per dus kemudian tidak menyentuh catatan lama.
            if (! $item->exists || $item->isDirty('product_unit_id') || $item->unit_label === null) {
                $unit = $item->product_unit_id
                    ? ProductUnit::query()
                        ->whereKey($item->product_unit_id)
                        ->where('product_id', $item->product_id)
                        ->where('is_active', true)
                        ->first()
                    : null;

                if ($item->product_unit_id && ! $unit) {
                    throw new InvalidArgumentException('Satuan tidak valid untuk produk ini.');
                }

                $item->unit_label = $unit?->label ?? Product::query()->whereKey($item->product_id)->value('unit') ?? 'pcs';
                $item->unit_conversion_factor = max(1, (int) ($unit?->conversion_factor ?? 1));
            }

            $factor = max(1, (int) $item->unit_conversion_factor);
            $base = (int) $item->unit_quantity * $factor;
            $total = round((int) $item->unit_quantity * (float) $item->unit_cost_price, 2);

            $item->quantity = $base;
            $item->line_total = $total;
            $item->cost_price = round($total / $base, 2);
        });
    }

    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }

    /**
     * Nilai baris: sesuai nota bila dicatat dalam satuan beli, selain itu harga dasar × jumlah.
     */
    public function lineTotal(): float
    {
        return $this->line_total !== null
            ? (float) $this->line_total
            : round((float) $this->cost_price * (int) $this->quantity, 2);
    }

    /**
     * Get the inventory that owns the item.
     */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    /**
     * Get the product for the item.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the subtotal (cost_price * quantity).
     */
    public function getSubtotalAttribute(): float
    {
        return $this->cost_price * $this->quantity;
    }

    /**
     * Get the stock after transaction.
     */
    public function getStockAfterAttribute(): int
    {
        $inventory = $this->inventory;

        if (! $inventory) {
            return $this->stock;
        }

        if ($inventory->type === 'in') {
            return $this->stock + $this->quantity;
        }

        if ($inventory->type === 'out') {
            return $this->stock - $this->quantity;
        }

        // For adjustment, quantity can be positive or negative
        return $this->stock + $this->quantity;
    }
}
