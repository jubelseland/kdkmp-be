<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Cart;
use App\Repositories\Contracts\CartRepositoryInterface;
use Illuminate\Support\Collection;

class CartRepository implements CartRepositoryInterface
{
    public function getByMember(
        int $memberId,
        array|string|null $productTypes = null,
        array $with = [
            'product.store',
            'product.categories',
            'productUnit',
        ],
    ): Collection {
        $query = Cart::query()
            ->where('member_id', $memberId)
            ->with($with);

        if (is_string($productTypes) && $productTypes !== '') {
            $query->whereHas('product', fn ($q) => $q->where('type', $productTypes));
        } elseif (is_array($productTypes) && $productTypes !== []) {
            $query->whereHas('product', fn ($q) => $q->whereIn('type', $productTypes));
        }

        return $query->get();
    }

    public function findByMember(int $memberId, int $cartId, array $with = []): ?Cart
    {
        $query = Cart::query()->where('member_id', $memberId);

        if ($with !== []) {
            $query->with($with);
        }

        return $query->find($cartId);
    }

    public function findWithTrashedByMemberProductUnit(
        int $memberId,
        int $productId,
        int $productUnitId,
    ): ?Cart {
        return Cart::withTrashed()
            ->where('member_id', $memberId)
            ->where('product_id', $productId)
            ->where('product_unit_id', $productUnitId)
            ->first();
    }

    public function create(array $data): Cart
    {
        return Cart::query()->create($data);
    }

    public function softDeleteByIds(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Cart::query()->whereIn('id', $ids)->delete();
    }
}
