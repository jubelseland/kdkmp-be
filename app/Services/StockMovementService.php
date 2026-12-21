<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Menulis kartu stok. Dipanggil tepat setelah stok produk berubah (di dalam transaksi DB yang sama),
 * sehingga `balance_after` selalu sama dengan stok produk saat itu.
 */
class StockMovementService
{
    /**
     * Hanya produk toko resmi yang punya kartu stok.
     */
    public function tracks(Product $product): bool
    {
        return (bool) $product->loadMissing('store')->store?->is_official;
    }

    /**
     * @param  int  $delta  Perubahan stok dalam satuan dasar (positif = masuk, negatif = keluar).
     * @param  Model|null  $reference  Dokumen atau transaksi pemicu.
     * @param  User|int|null  $actor  Pengguna/pembeli pemicu; bawaan pengguna yang sedang login.
     */
    public function record(
        Product $product,
        string $type,
        int $delta,
        ?Model $reference = null,
        ?string $referenceNumber = null,
        User|int|null $actor = null,
        ?string $note = null,
    ): ?StockMovement {
        if ($delta === 0 || ! $this->tracks($product)) {
            return null;
        }

        $balance = (int) Product::withTrashed()->whereKey($product->id)->value('stock_quantity');
        $actor = $this->resolveActor($actor);

        // Produk yang stoknya sudah ada sebelum kartu stok mulai tercatat: baris pertama adalah saldo awal.
        $before = $balance - $delta;
        if ($before !== 0 && ! StockMovement::query()->where('product_id', $product->id)->exists()) {
            StockMovement::query()->create([
                'cooperative_id' => $product->cooperative_id,
                'store_id' => $product->store_id,
                'product_id' => $product->id,
                'type' => StockMovement::TYPE_OPENING,
                'quantity_change' => $before,
                'balance_after' => $before,
                'note' => 'Saldo awal',
                'occurred_at' => now(),
            ]);
        }

        return StockMovement::query()->create([
            'cooperative_id' => $product->cooperative_id,
            'store_id' => $product->store_id,
            'product_id' => $product->id,
            'type' => $type,
            'quantity_change' => $delta,
            'balance_after' => $balance,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'reference_number' => $referenceNumber,
            'actor_user_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }

    private function resolveActor(User|int|null $actor): ?User
    {
        if (is_int($actor)) {
            return User::query()->find($actor);
        }

        if ($actor instanceof User) {
            return $actor;
        }

        $authenticated = Auth::user();

        return $authenticated instanceof User ? $authenticated : null;
    }
}
