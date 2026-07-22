<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Cart;
use Illuminate\Support\Collection;

interface CartRepositoryInterface
{
    /**
     * @param  list<string>|string|null  $productTypes
     * @param  list<string>  $with
     * @return Collection<int, Cart>
     */
    public function getByMember(
        int $memberId,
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
    public function findByMember(int $memberId, int $cartId, array $with = []): ?Cart;

    public function findWithTrashedByMemberProductUnit(
        int $memberId,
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
}
