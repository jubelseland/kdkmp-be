<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class MarketplaceRepository implements MarketplaceRepositoryInterface
{
    public function paginateStores(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Store::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', $filters['is_active'] ?? true)
            ->orderBy('display_order')
            ->orderBy('name');

        if (! empty($filters['type'])) {
            $query->whereIn('store_type', $filters['type']);
        }

        return $query->paginate($perPage);
    }

    public function findActiveStore(int $cooperativeId, int $storeId): ?Store
    {
        return Store::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->find($storeId);
    }

    public function paginateStoreProducts(int $storeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Product::query()
            ->ownGoods()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->with(['categories', 'units.tiers']);

        if (array_key_exists('is_featured', $filters) && $filters['is_featured'] !== null) {
            $query->where('is_featured', $filters['is_featured']);
        }

        if ($filters['in_stock'] ?? true) {
            $query->where('stock_quantity', '>', 0);
        }

        return $query->orderBy('is_featured', 'desc')
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function paginateProducts(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Product::query()
            ->ownGoods()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->with(['store', 'categories', 'units.tiers']);

        if (! empty($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        if (! empty($filters['category_id'])) {
            $categoryId = $filters['category_id'];
            $query->whereHas('categories', function ($q) use ($categoryId) {
                $q->where('product_categories.id', $categoryId);
            });
        }

        if (! empty($filters['type'])) {
            $query->whereIn('type', $filters['type']);
        }

        if (array_key_exists('is_featured', $filters) && $filters['is_featured'] !== null) {
            $query->where('is_featured', $filters['is_featured']);
        }

        if ($filters['in_stock'] ?? true) {
            $query->where('stock_quantity', '>', 0);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (isset($filters['min_price'])) {
            $query->where('selling_price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('selling_price', '<=', $filters['max_price']);
        }

        return match ($filters['sort_by'] ?? 'name') {
            'price_asc' => $query->orderBy('selling_price', 'asc')->paginate($perPage),
            'price_desc' => $query->orderBy('selling_price', 'desc')->paginate($perPage),
            'newest' => $query->orderBy('created_at', 'desc')->paginate($perPage),
            default => $query->orderBy('is_featured', 'desc')->orderBy('name', 'asc')->paginate($perPage),
        };
    }

    public function findActiveProduct(int $cooperativeId, string $identifier): ?Product
    {
        return Product::query()
            ->ownGoods()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where(function ($query) use ($identifier) {
                $query->where('id', $identifier)
                    ->orWhere('slug', $identifier);
            })
            ->with(['store', 'categories', 'units.tiers'])
            ->first();
    }

    public function listCategories(int $cooperativeId, array $filters = []): Collection
    {
        $query = ProductCategory::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->withCount(['children as active_children_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('display_order')
            ->orderBy('name');

        if (! empty($filters['type'])) {
            $query->whereIn('type', $filters['type']);
        }

        $parentMode = $filters['parent_mode'] ?? 'root';

        if ($parentMode === 'root') {
            $query->whereNull('parent_id');
        } elseif ($parentMode === 'specific') {
            $query->where('parent_id', $filters['parent_id']);
        }

        if ($filters['include_children'] ?? false) {
            $query->with('children');
        }

        return $query->get();
    }

    public function findActiveCategory(int $cooperativeId, string $identifier): ?ProductCategory
    {
        return ProductCategory::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where(function ($query) use ($identifier) {
                $query->where('id', $identifier)
                    ->orWhere('slug', $identifier);
            })
            ->with(['parent', 'children'])
            ->first();
    }
}
