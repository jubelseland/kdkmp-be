<?php

namespace App\Models;

use App\Enums\ConsignmentScheme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Satu barang dalam satu setoran, dengan tanggal kedaluwarsanya. Sisanya tersimpan di lapisan stoknya. */
class ConsignmentReceiptItem extends Model
{
    protected $fillable = [
        'consignment_receipt_id',
        'product_id',
        'quantity',
        'expires_on',
        'scheme',
        'scheme_value',
        'selling_price',
        'payable_per_unit',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'expires_on' => 'date',
            'scheme' => ConsignmentScheme::class,
            'scheme_value' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'payable_per_unit' => 'decimal:2',
        ];
    }

    /** Sudah lewat tanggal: masih boleh dijual pada tanggal kedaluwarsanya, tidak sesudahnya. */
    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceipt::class, 'consignment_receipt_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function stockLayer(): HasOne
    {
        return $this->hasOne(ProductStockLayer::class);
    }
}
