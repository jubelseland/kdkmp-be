<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Store extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'name',
        'slug',
        'store_type',
        'description',
        'logo',
        'address',
        'phone',
        'operating_hours',
        'is_active',
        'is_official',
        'display_order',
        'latitude',
        'longitude',
        'location',
    ];

    protected $casts = [
        'operating_hours' => 'array',
        'is_active' => 'boolean',
        'is_official' => 'boolean',
        'display_order' => 'integer',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Store $store): void {
            if (filled($store->name) && filled($store->cooperative_id)) {
                $store->slug = $store->generateUniqueSlug((string) $store->name);
            }
        });

        static::updating(function (Store $store): void {
            if ($store->isDirty('name') && filled($store->name) && filled($store->cooperative_id)) {
                $store->slug = $store->generateUniqueSlug((string) $store->name);
            }
        });
    }

    /**
     * Set the name attribute. Slug di-generate ulang saat creating/updating jika cooperative_id sudah ada.
     */
    public function setNameAttribute($value): void
    {
        $this->attributes['name'] = $value;

        $cooperativeId = $this->attributes['cooperative_id'] ?? $this->cooperative_id ?? null;

        if (! empty($value) && ! empty($cooperativeId)) {
            $this->attributes['slug'] = $this->generateUniqueSlug($value);
        } elseif (! empty($value) && empty($this->attributes['slug'] ?? null)) {
            $this->attributes['slug'] = Str::slug((string) $value) ?: 'toko';
        }
    }

    public function generateUniqueSlug(string $name): string
    {
        $cooperativeId = $this->attributes['cooperative_id'] ?? $this->cooperative_id ?? null;
        $baseSlug = Str::slug((string) $name) ?: 'toko';
        $slug = $baseSlug;
        $counter = 2;

        if (empty($cooperativeId)) {
            return $slug;
        }

        while (static::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('slug', $slug)
            ->when($this->id, fn ($query) => $query->where('id', '!=', $this->id))
            ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Get the cooperative that owns the store.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the products for the store.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the orders for the store through order details.
     */
    public function orders(): HasManyThrough
    {
        return $this->hasManyThrough(
            Order::class,
            OrderDetail::class,
            'store_id', // Foreign key on order_details table
            'id', // Foreign key on orders table
            'id', // Local key on stores table
            'order_id' // Local key on order_details table
        )->distinct(); // Menambahkan distinct untuk menghindari duplikasi
    }

    /**
     * Get the POS transactions for the store.
     */
    public function posTransactions(): HasMany
    {
        return $this->hasMany(PosTransaction::class);
    }

    /**
     * Get the inventories for the store.
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * Scope a query to only include active stores.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include stores by type.
     */
    public function scopeByType($query, $type)
    {
        return $query->where('store_type', $type);
    }

    /**
     * Scope a query to only include official store.
     */
    public function scopeOfficial($query)
    {
        return $query->where('is_official', true);
    }

    /**
     * Koordinat peta (Filament Google Maps) — bukan kolom database; disimpan ke latitude/longitude.
     */
    protected function location(): Attribute
    {
        return Attribute::make(
            get: function (): ?array {
                if ($this->latitude === null || $this->longitude === null) {
                    return null;
                }

                if ($this->latitude === '' || $this->longitude === '') {
                    return null;
                }

                return [
                    'lat' => (float) $this->latitude,
                    'lng' => (float) $this->longitude,
                ];
            },
            set: function (?array $value): array {
                if (! is_array($value)) {
                    return [
                        'latitude' => null,
                        'longitude' => null,
                    ];
                }

                return [
                    'latitude' => isset($value['lat']) ? (string) $value['lat'] : null,
                    'longitude' => isset($value['lng']) ? (string) $value['lng'] : null,
                ];
            },
        );
    }
}
