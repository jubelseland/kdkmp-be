<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Cart;
use App\Models\User;
use App\Repositories\Contracts\CartRepositoryInterface;
use Illuminate\Support\Collection;

class CartRepository implements CartRepositoryInterface
{
    public function getByBuyer(
        User $buyer,
        array|string|null $productTypes = null,
        array $with = [
            'product.store',
            'product.categories',
            'productUnit',
        ],
    ): Collection {
        $query = Cart::query()
            ->ownedBy($buyer)
            ->with($with);

        if (is_string($productTypes) && $productTypes !== '') {
            $query->whereHas('product', fn ($q) => $q->where('type', $productTypes));
        } elseif (is_array($productTypes) && $productTypes !== []) {
            $query->whereHas('product', fn ($q) => $q->whereIn('type', $productTypes));
        }

        return $query->get();
    }

    public function findByBuyer(User $buyer, int $cartId, array $with = []): ?Cart
    {
        $query = Cart::query()->ownedBy($buyer);

        if ($with !== []) {
            $query->with($with);
        }

        return $query->find($cartId);
    }

    public function findWithTrashedByBuyerProductUnit(
        User $buyer,
        int $productId,
        int $productUnitId,
    ): ?Cart {
        return Cart::withTrashed()
            ->ownedBy($buyer)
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
