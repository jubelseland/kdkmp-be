<?php

namespace App\Observers;

use App\Models\ProductCategory;
use Illuminate\Support\Str;

class ProductCategoryObserver
{
    /**
     * Handle the ProductCategory "creating" event.
     * Auto-generate unique slug.
     */
    public function creating(ProductCategory $category): void
    {
        // Auto-generate unique slug if cooperative_id and name are set
        if ($category->cooperative_id && $category->name) {
            $category->slug = $this->generateUniqueSlug($category->name, $category->cooperative_id);
        }
    }

    /**
     * Handle the ProductCategory "updating" event.
     * Regenerate slug if name changed.
     */
    public function updating(ProductCategory $category): void
    {
        // Regenerate slug if name changed to ensure uniqueness
        if ($category->cooperative_id && $category->isDirty('name') && $category->name) {
            $category->slug = $this->generateUniqueSlug($category->name, $category->cooperative_id, $category->id);
        }
    }

    /**
     * Generate unique slug untuk category.
     * Jika slug sudah ada, tambahkan suffix -2, -3, dst.
     * 
     * @param string $name
     * @param int $cooperativeId
     * @param int|null $excludeId ID category yang di-exclude (untuk update)
     * @return string
     */
    protected function generateUniqueSlug(string $name, int $cooperativeId, ?int $excludeId = null): string
    {
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 2;

        // Loop sampai menemukan slug yang unik
        while ($this->slugExists($slug, $cooperativeId, $excludeId)) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Check apakah slug sudah ada di cooperative yang sama.
     * 
     * @param string $slug
     * @param int $cooperativeId
     * @param int|null $excludeId ID category yang di-exclude (untuk update)
     * @return bool
     */
    protected function slugExists(string $slug, int $cooperativeId, ?int $excludeId = null): bool
    {
        $query = ProductCategory::where('cooperative_id', $cooperativeId)
            ->where('slug', $slug);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    /**
     * Handle the ProductCategory "created" event.
     */
    public function created(ProductCategory $category): void
    {
        //
    }

    /**
     * Handle the ProductCategory "updated" event.
     */
    public function updated(ProductCategory $category): void
    {
        //
    }

    /**
     * Handle the ProductCategory "deleted" event.
     */
    public function deleted(ProductCategory $category): void
    {
        //
    }

    /**
     * Handle the ProductCategory "restored" event.
     */
    public function restored(ProductCategory $category): void
    {
        //
    }

    /**
     * Handle the ProductCategory "force deleted" event.
     */
    public function forceDeleted(ProductCategory $category): void
    {
        //
    }
}

