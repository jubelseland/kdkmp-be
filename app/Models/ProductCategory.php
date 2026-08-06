<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ProductCategory extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'parent_id',
        'name',
        'slug',
        'description',
        'icon',
        'type',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Set the name attribute and auto-generate unique slug.
     * Slug akan selalu di-generate dari name (untuk create dan update).
     */
    public function setNameAttribute($value)
    {
        $this->attributes['name'] = $value;

        // Generate slug otomatis dari name (selalu regenerate untuk memastikan konsistensi)
        if (! empty($value)) {
            $this->attributes['slug'] = $this->generateUniqueSlug($value);
        }
    }

    /**
     * Generate unique slug untuk category.
     * Jika slug sudah ada, tambahkan suffix -2, -3, dst.
     */
    protected function generateUniqueSlug(string $name): string
    {
        $cooperativeId = $this->attributes['cooperative_id'] ?? $this->cooperative_id ?? null;

        // Jika cooperative_id belum ada, gunakan 1 sebagai fallback
        if (empty($cooperativeId)) {
            $cooperativeId = 1;
        }

        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 2;

        // Loop sampai menemukan slug yang unik (termasuk soft-deleted)
        while (static::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('slug', $slug)
            ->where('id', '!=', $this->id ?? 0)
            ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Get the cooperative that owns the category.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the parent category.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'parent_id');
    }

    /**
     * Get the child categories.
     */
    public function children(): HasMany
    {
        return $this->hasMany(ProductCategory::class, 'parent_id');
    }

    /**
     * Get the products for the category.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_category', 'category_id', 'product_id');
    }

    /**
     * Scope a query to only include active categories.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include root categories.
     */
    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Scope a query to filter by type.
     */
    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope a query to only include grocery categories.
     */
    public function scopeGrocery($query)
    {
        return $query->where('type', 'grocery');
    }

    /**
     * Scope a query to only include pharmacy categories.
     */
    public function scopePharmacy($query)
    {
        return $query->where('type', 'pharmacy');
    }

    /**
     * Scope a query to only include general categories.
     */
    public function scopeGeneral($query)
    {
        return $query->where('type', 'general');
    }
}
