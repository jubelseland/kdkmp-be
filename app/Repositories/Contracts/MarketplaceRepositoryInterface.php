<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface MarketplaceRepositoryInterface
{
    /**
     * @param  array{type?: list<string>|null, is_active?: bool}  $filters
     */
    public function paginateStores(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findActiveStore(int $cooperativeId, int $storeId): ?Store;

    /**
     * @param  array{is_featured?: bool|null, in_stock?: bool}  $filters
     */
    public function paginateStoreProducts(int $storeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * @param  array{
     *     store_id?: int|null,
     *     category_id?: int|null,
     *     type?: list<string>|null,
     *     is_featured?: bool|null,
     *     in_stock?: bool,
     *     search?: string|null,
     *     min_price?: float|null,
     *     max_price?: float|null,
     *     sort_by?: string
     * }  $filters
     */
    public function paginateProducts(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findActiveProduct(int $cooperativeId, string $identifier): ?Product;

    /**
     * @param  array{
     *     type?: list<string>|null,
     *     parent_mode?: 'root'|'all'|'specific',
     *     parent_id?: int|null,
     *     include_children?: bool
     * }  $filters
     * @return Collection<int, ProductCategory>
     */
    public function listCategories(int $cooperativeId, array $filters = []): Collection;

    public function findActiveCategory(int $cooperativeId, string $identifier): ?ProductCategory;
}
