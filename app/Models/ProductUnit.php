<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductUnit extends Model
{
    protected $fillable = [
        'product_id',
        'cooperative_id',
        'label',
        'unit',
        'conversion_factor',
        'selling_price',
        'member_selling_price',
        'is_default',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'integer',
            'selling_price' => 'decimal:2',
            'member_selling_price' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(ProductUnitTier::class)->orderBy('min_quantity');
    }

    /**
     * Hitung harga efektif per unit ini untuk qty dan konteks anggota tertentu.
     *
     * Urutan prioritas:
     * 1. Tier harga (grosir) — cari tier tertinggi yang min_quantity <= $qty
     * 2. Harga anggota (member_selling_price) jika $memberId diisi
     * 3. Harga tetap satuan (selling_price)
     */
    public function effectivePrice(int $qty, ?int $memberId): float
    {
        // Cari tier grosir yang berlaku (ambil yang min_quantity tertinggi <= qty)
        $applicableTier = $this->tiers
            ->filter(fn (ProductUnitTier $t) => $t->min_quantity <= $qty)
            ->sortByDesc('min_quantity')
            ->first();

        if ($applicableTier) {
            if ($memberId && $applicableTier->member_price !== null) {
                return max(0.0, (float) $applicableTier->member_price);
            }

            return max(0.0, (float) $applicableTier->price);
        }

        // Tidak ada tier — pakai harga tetap satuan
        if ($memberId && $this->member_selling_price !== null) {
            return max(0.0, (float) $this->member_selling_price);
        }

        return max(0.0, (float) $this->selling_price);
    }

    /** Stok (dalam satuan dasar) dinyatakan dalam satuan ini, misalnya "3 dus, sisa 34 pcs". */
    public function stockText(int $stock, string $baseUnit): string
    {
        [$full, $rest] = $this->splitStock($stock);

        return number_format($full, 0, ',', '.')." {$this->unit}".($rest > 0 ? ', sisa '.number_format($rest, 0, ',', '.')." {$baseUnit}" : '');
    }

    /** @return array{0: int, 1: int} Jumlah satuan utuh dan sisanya dalam satuan dasar. */
    public function splitStock(int $stock): array
    {
        $stock = max(0, $stock);
        $factor = max(1, $this->conversion_factor);

        return [intdiv($stock, $factor), $stock % $factor];
    }

    /**
     * Scope: hanya unit aktif, urut berdasarkan sort_order.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
