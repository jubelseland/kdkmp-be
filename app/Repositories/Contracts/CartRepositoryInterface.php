<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Cart;
use App\Models\User;
use Illuminate\Support\Collection;

interface CartRepositoryInterface
{
    /**
     * @param  list<string>|string|null  $productTypes
     * @param  list<string>  $with
     * @return Collection<int, Cart>
     */
    public function getByBuyer(
        User $buyer,
        array|string|null $productTypes = null,
        array $with = [
            'product.store',
            'product.categories',
            'productUnit',
        ],
    ): Collection;

    /**
     * @param  list<string>  $with
     */
    public function findByBuyer(User $buyer, int $cartId, array $with = []): ?Cart;

    public function findWithTrashedByBuyerProductUnit(
        User $buyer,
        int $productId,
        int $productUnitId,
    ): ?Cart;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Cart;

    /**
     * @param  list<int>  $ids
     */
    public function softDeleteByIds(array $ids): void;

    /**
     * @param  array<int, int>  $ids
     */
    public function restoreByIds(array $ids): void;

    public function baseQuantityInOtherUnits(User $buyer, int $productId, ?int $exceptCartId = null, ?int $exceptProductUnitId = null): int;
}
