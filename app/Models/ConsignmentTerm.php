<?php

namespace App\Models;

use App\Enums\ConsignmentScheme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Kesepakatan bagi hasil dan harga jual satu barang titipan. Baris terbaru yang berlaku; perubahan ditulis
 * sebagai baris baru supaya terlihat siapa yang mengubah dan kapan.
 */
class ConsignmentTerm extends Model
{
    protected $fillable = [
        'cooperative_id',
        'product_id',
        'scheme',
        'value',
        'selling_price',
        'member_selling_price',
        'price_list',
        'effective_from',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'scheme' => ConsignmentScheme::class,
            'value' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'member_selling_price' => 'decimal:2',
            'price_list' => 'array',
            'effective_from' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat harga titipan tidak bisa diubah; tulis baris baru.'));
    }

    public function describe(): string
    {
        return $this->scheme->describe((float) $this->value);
    }

    /** Harga jual normal satu satuan jual menurut kesepakatan ini; null bila satuannya tidak tercatat di sini. */
    public function normalPriceForUnit(?int $productUnitId): ?float
    {
        if ($productUnitId === null) {
            return (float) $this->selling_price;
        }

        $unit = collect($this->price_list['units'] ?? [])->firstWhere('id', $productUnitId);

        return $unit ? (float) $unit['selling_price'] : null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
