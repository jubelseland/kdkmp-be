<?php

namespace App\Services;

use App\Data\ProductCategoryStoreResult;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductCategoryService
{
    /**
     * Buat kategori baru, atau pulihkan dari arsip jika slug yang sama pernah dipakai di koperasi ini.
     */
    public function createOrRestore(array $data, int $cooperativeId): ProductCategoryStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $baseSlug = Str::slug((string) ($data['name'] ?? '')) ?: 'kategori';

        return DB::transaction(function () use ($data, $cooperativeId, $baseSlug): ProductCategoryStoreResult {
            $active = ProductCategory::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('slug', $baseSlug)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'name' => "Kategori \"{$active->name}\" dengan slug \"{$baseSlug}\" sudah ada.",
                ]);
            }

            $trashed = ProductCategory::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('slug', $baseSlug)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->fill($data);
                $trashed->slug = $baseSlug;
                $trashed->save();

                return new ProductCategoryStoreResult($trashed->fresh(), true);
            }

            $category = new ProductCategory;
            $category->fill($data);
            $category->cooperative_id = $cooperativeId;
            $category->slug = $category->generateUniqueSlug((string) $data['name']);
            $category->save();

            return new ProductCategoryStoreResult($category->fresh(), false);
        });
    }
}
