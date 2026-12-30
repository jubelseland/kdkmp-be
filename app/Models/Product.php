<?php

namespace App\Models;

use App\Enums\ConsignmentCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use SoftDeletes;

    /** Batas stok "hampir habis" (unit) bawaan. Bisa di-override via config pos.low_stock_threshold. */
    public const LOW_STOCK_THRESHOLD = 5;

    protected $fillable = [
        'cooperative_id',
        'store_id',
        'sku',
        'barcode',
        'simkopdes_product_code',
        'name',
        'slug',
        'description',
        'purchase_price',
        'selling_price',
        'member_selling_price',
        'unit',
        'stock_quantity',
        'weight',
        'requires_prescription',
        'expiry_date',
        'images',
        'type',
        'is_consignment',
        'supplier_id',
        'consignment_category',
        'expiry_alert_days',
        'is_weighed',
        'food_permit_number',
        'halal_number',
        'is_featured',
        'is_active',
    ];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'member_selling_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'weight' => 'decimal:2',
        'requires_prescription' => 'boolean',
        'expiry_date' => 'date',
        'images' => 'array',
        'is_consignment' => 'boolean',
        'consignment_category' => ConsignmentCategory::class,
        'expiry_alert_days' => 'integer',
        'is_weighed' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Set the name attribute.
     * Note: Slug is now auto-generated in ProductObserver to ensure uniqueness.
     */
    public function setNameAttribute($value)
    {
        $this->attributes['name'] = $value;
    }

    /**
     * True jika stok produk berada di batas "hampir habis" atau di bawahnya.
     */
    public function isLowStock(): bool
    {
        return $this->stock_quantity > 0 && $this->stock_quantity <= static::lowStockThreshold();
    }

    /**
     * Batas stok "hampir habis" yang berlaku (config, dengan fallback konstanta).
     */
    public static function lowStockThreshold(): int
    {
        return (int) config('pos.low_stock_threshold', static::LOW_STOCK_THRESHOLD);
    }

    /**
     * Harga jual per unit untuk konteks POS: anggota terpilih + ada harga anggota → pakai member_selling_price.
     */
    public function effectiveSellingPriceForMember(?int $memberId): float
    {
        $regular = (float) $this->selling_price;

        if ($memberId && $this->member_selling_price !== null) {
            return max(0.0, (float) $this->member_selling_price);
        }

        return $regular;
    }

    /**
     * Get the cooperative that owns the product.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the store that owns the product.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Daftar favorit akun pembeli untuk produk ini.
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(ProductFavorite::class);
    }

    public function simkopdesNationalProduct(): BelongsTo
    {
        return $this->belongsTo(SimkopdesNationalProduct::class, 'simkopdes_product_code', 'product_code');
    }

    /**
     * Get the categories for the product.
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'product_category', 'product_id', 'category_id');
    }

    /**
     * Get the POS transaction details for the product.
     */
    public function posTransactionDetails(): HasMany
    {
        return $this->hasMany(PosTransactionDetail::class);
    }

    /**
     * Get the inventory items for the product.
     */
    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    /**
     * Lapisan stok FIFO (batch masuk + sisa qty + harga pokok).
     */
    public function stockLayers(): HasMany
    {
        return $this->hasMany(ProductStockLayer::class);
    }

    /** Penitip barang titipan; null untuk barang milik koperasi. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Riwayat skema bagi hasil dan harga barang titipan, terbaru lebih dulu. */
    public function consignmentTerms(): HasMany
    {
        return $this->hasMany(ConsignmentTerm::class)->orderByDesc('id');
    }

    /** Kesepakatan bagi hasil yang berlaku sekarang. */
    public function consignmentTerm(): HasOne
    {
        return $this->hasOne(ConsignmentTerm::class)->latestOfMany();
    }

    public function consignmentReceiptItems(): HasMany
    {
        return $this->hasMany(ConsignmentReceiptItem::class);
    }

    public function consignmentEntries(): HasMany
    {
        return $this->hasMany(ConsignmentEntry::class);
    }

    public function consignmentCountItems(): HasMany
    {
        return $this->hasMany(ConsignmentCountItem::class);
    }

    public function consignmentReturns(): HasMany
    {
        return $this->hasMany(ConsignmentReturn::class);
    }

    /** Hanya barang milik koperasi sendiri, tanpa barang titipan. */
    public function scopeOwnGoods(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_consignment'), false);
    }

    /** Hanya barang titipan. */
    public function scopeConsigned(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_consignment'), true);
    }

    /**
     * Satuan-satuan jual produk (multi satuan / harga).
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort_order');
    }

    /**
     * Satuan aktif selain satuan dasar, misalnya pack dan dus.
     *
     * @return Collection<int, ProductUnit>
     */
    public function largerUnits(): Collection
    {
        return $this->units->filter(fn (ProductUnit $unit): bool => $unit->is_active && $unit->conversion_factor > 1)->values();
    }

    /**
     * Pastikan produk punya minimal satu satuan default aktif.
     * Dipakai untuk data legacy sebelum fitur multi satuan.
     */
    public function ensureDefaultUnit(): ProductUnit
    {
        $active = $this->units()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($active) {
            if (! $active->is_default) {
                $this->units()->whereKeyNot($active->id)->update(['is_default' => false]);
                $active->forceFill(['is_default' => true])->save();
            }

            return $active;
        }

        $inactive = $this->units()->orderBy('sort_order')->orderBy('id')->first();

        if ($inactive) {
            $this->units()->update(['is_default' => false]);
            $inactive->forceFill([
                'is_active' => true,
                'is_default' => true,
            ])->save();

            return $inactive->fresh();
        }

        $unitCode = trim((string) ($this->unit ?? '')) ?: 'pcs';

        return $this->units()->create([
            'cooperative_id' => $this->cooperative_id,
            'label' => ucfirst($unitCode),
            'unit' => $unitCode,
            'conversion_factor' => 1,
            'selling_price' => (float) ($this->selling_price ?? 0),
            'member_selling_price' => $this->member_selling_price !== null
                ? (float) $this->member_selling_price
                : null,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }

    /**
     * Scope a query to only include active products.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include featured products.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope a query to only include products in stock.
     */
    public function scopeInStock($query)
    {
        return $query->where('stock_quantity', '>', 0);
    }

    /**
     * Get the selling price formatted as currency.
     */
    public function getSellingPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->selling_price, 0, ',', '.');
    }

    /**
     * Get the purchase price formatted as currency.
     */
    public function getPurchasePriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->purchase_price, 0, ',', '.');
    }

    /**
     * Scope a query to filter by type.
     */
    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope a query to only include grocery products.
     */
    public function scopeGrocery($query)
    {
        return $query->where('type', 'grocery');
    }

    /**
     * Scope a query to only include pharmacy products.
     */
    public function scopePharmacy($query)
    {
        return $query->where('type', 'pharmacy');
    }

    /**
     * Scope a query to only include general products.
     */
    public function scopeGeneral($query)
    {
        return $query->where('type', 'general');
    }

    /**
     * Scope a query to search product by barcode.
     */
    public function scopeByBarcode($query, $barcode)
    {
        return $query->where('barcode', $barcode);
    }

    /**
     * Scope a query to search product by SKU or barcode.
     */
    public function scopeBySkuOrBarcode($query, $code)
    {
        return $query->where(function ($q) use ($code) {
            $q->where('sku', $code)
                ->orWhere('barcode', $code);
        });
    }

    /**
     * Get the full URLs for the product images.
     */
    public function getImageUrlsAttribute(): array
    {
        $imagePaths = $this->images;
        if (is_null($imagePaths) || ! is_array($imagePaths)) {
            return [];
        }

        return array_map(function ($path) {
            return Storage::disk('s3-proxy')->url($path);
        }, $imagePaths);
    }
}
