<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hasil hitung satu barang titipan. Disimpan apa adanya; salah hitung diperbaiki dengan hitungan berikutnya. */
class ConsignmentCountItem extends Model
{
    protected $fillable = [
        'consignment_count_id',
        'product_id',
        'system_quantity',
        'shelf_quantity',
        'expired_quantity',
        'damaged_quantity',
        'store_damaged_quantity',
        'lost_quantity',
        'surplus_quantity',
        'returned_quantity',
        'sold_quantity',
        'sold_amount',
        'compensation_amount',
        'surplus_amount',
    ];

    protected function casts(): array
    {
        return [
            'system_quantity' => 'integer',
            'shelf_quantity' => 'integer',
            'expired_quantity' => 'integer',
            'damaged_quantity' => 'integer',
            'store_damaged_quantity' => 'integer',
            'lost_quantity' => 'integer',
            'surplus_quantity' => 'integer',
            'returned_quantity' => 'integer',
            'sold_quantity' => 'integer',
            'sold_amount' => 'decimal:2',
            'compensation_amount' => 'decimal:2',
            'surplus_amount' => 'decimal:2',
        ];
    }

    /** Barang yang diganti koperasi: hilang atau rusak karena toko. */
    public function compensatedQuantity(): int
    {
        return $this->lost_quantity + $this->store_damaged_quantity;
    }

    public function consignmentCount(): BelongsTo
    {
        return $this->belongsTo(ConsignmentCount::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
