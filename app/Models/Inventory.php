<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'cooperative_id',
        'store_id',
        'reference_number',
        'type',
        'source',
        'source_note',
        'payment_method_type',
        'purchased_at',
        'total',
        'notes',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'total' => 'decimal:2',
        'purchased_at' => 'date',
    ];

    protected static function booted(): void
    {
        // Keterangan sumber hanya berlaku untuk "Lainnya"; dibersihkan bila sumbernya diganti.
        static::saving(function (Inventory $inventory): void {
            if ($inventory->source !== 'other') {
                $inventory->source_note = null;
            }
        });
    }

    /**
     * Get the cooperative that owns the inventory.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the store that owns the inventory.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the user who created the inventory.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the items for the inventory.
     */
    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    /**
     * Scope a query to only include inventories of a given type.
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope a query to only include inventories of a given source.
     */
    public function scopeOfSource($query, string $source)
    {
        return $query->where('source', $source);
    }

    /**
     * Get the type label.
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'in' => 'Masuk',
            'out' => 'Keluar',
            'adjustment' => 'Penyesuaian',
            default => $this->type,
        };
    }

    /**
     * Get the source label based on type.
     */
    public function getSourceLabelAttribute(): string
    {
        if ($this->source === 'other' && filled($this->source_note)) {
            return "Lainnya: {$this->source_note}";
        }

        if ($this->type === 'in') {
            return match ($this->source) {
                'purchase' => 'Pembelian',
                'return' => 'Retur',
                'donation' => 'Donasi',
                'other' => 'Lainnya',
                default => $this->source,
            };
        }

        if ($this->type === 'out') {
            return match ($this->source) {
                'damaged' => 'Rusak',
                'expired' => 'Kadaluarsa',
                'lost' => 'Hilang',
                'other' => 'Lainnya',
                default => $this->source,
            };
        }

        if ($this->type === 'adjustment') {
            return match ($this->source) {
                'opname' => 'Stock Opname',
                'correction' => 'Koreksi',
                'other' => 'Lainnya',
                default => $this->source,
            };
        }

        return $this->source;
    }

    /**
     * Get the payment method type label.
     */
    public function getPaymentMethodTypeLabelAttribute(): string
    {
        return match ($this->payment_method_type) {
            'cash' => 'Tunai',
            'bank' => 'Bank Transfer',
            'utang' => 'Utang/Kredit',
            default => $this->payment_method_type,
        };
    }
}
