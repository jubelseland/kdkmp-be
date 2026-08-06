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

    protected static function booted(): void
    {
        // Regenerasi slug setelah cooperative_id tersedia (tenancy Filament sering set belakangan).
        static::creating(function (ProductCategory $category): void {
            if (filled($category->name) && filled($category->cooperative_id)) {
                $category->slug = $category->generateUniqueSlug((string) $category->name);
            }
        });

        static::updating(function (ProductCategory $category): void {
            if ($category->isDirty('name') && filled($category->name) && filled($category->cooperative_id)) {
                $category->slug = $category->generateUniqueSlug((string) $category->name);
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
            $this->attributes['slug'] = Str::slug($value) ?: 'kategori';
        }
    }

    /**
     * Generate unique slug untuk category (termasuk soft-deleted).
     */
    public function generateUniqueSlug(string $name): string
    {
        $cooperativeId = $this->attributes['cooperative_id'] ?? $this->cooperative_id ?? null;

        $baseSlug = Str::slug($name) ?: 'kategori';
        $slug = $baseSlug;
        $counter = 2;

        if (empty($cooperativeId)) {
            return $slug;
        }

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
