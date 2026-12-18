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

    /**
     * Jumlah (dalam satuan dasar) produk ini di keranjang pembeli pada satuan lain.
     * Dipakai agar stok dicek dari total semua satuan, mis. 1 pcs + 1 karton.
     */
    public function baseQuantityInOtherUnits(User $buyer, int $productId, ?int $exceptCartId = null, ?int $exceptProductUnitId = null): int
    {
        return (int) Cart::query()
            ->ownedBy($buyer)
            ->where('product_id', $productId)
            ->when($exceptCartId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->when($exceptProductUnitId, fn ($query, $id) => $query->where('product_unit_id', '!=', $id))
            ->with('productUnit')
            ->get()
            ->sum(fn (Cart $cart): int => (int) $cart->quantity * max(1, (int) ($cart->productUnit?->conversion_factor ?? 1)));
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

    /** Kembalikan item keranjang yang baru dihapus (mis. checkout dibatalkan karena pembayaran gagal dibuat). */
    public function restoreByIds(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Cart::withTrashed()->whereIn('id', $ids)->restore();
    }
}
