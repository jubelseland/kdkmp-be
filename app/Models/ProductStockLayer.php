<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStockLayer extends Model
{
    protected $fillable = [
        'product_id',
        'cooperative_id',
        'quantity_remaining',
        'unit_cost',
        'inventory_item_id',
        'consignment_receipt_item_id',
        'opened_at',
    ];

    protected $casts = [
        'quantity_remaining' => 'integer',
        'unit_cost' => 'decimal:2',
        'opened_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    /** Setoran asal, khusus lapisan stok barang titipan. */
    public function consignmentReceiptItem(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceiptItem::class);
    }
}
