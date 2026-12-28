<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Helpers\NumberGenerator;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentReceiptItem;
use App\Models\ConsignmentReturn;
use App\Models\Member;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use App\Support\ConcurrentUpdate;
use App\Support\ConsignmentQuantity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hitung sisa barang titipan. Catatan aplikasi dibandingkan dengan isi rak, tiap kekurangan diberi sebab, lalu
 * penjualan sampai hitungan itu boleh dibayarkan ke penitip.
 *
 * Kedaluwarsa dan rusak wajar ditanggung penitip. Hilang dan rusak karena toko diganti koperasi sebesar hak penitip.
 */
class ConsignmentCountService
{
    /** Sebab kekurangan: kunci isian => namanya untuk pengguna. */
    public const CAUSES = [
        'expired' => 'kedaluwarsa',
        'damaged' => 'rusak wajar',
        'store_damaged' => 'rusak karena toko',
        'lost' => 'hilang',
    ];

    public function __construct(
        private readonly ConsignmentAccess $access,
        private readonly ConsignmentSaleService $sales,
        private readonly ConsignmentReturnService $returns,
        private readonly ConsignmentJournalService $journals,
        private readonly ProductFifoStockService $fifo,
        private readonly StockMovementService $stockCard,
    ) {}

    /**
     * Barang penitip yang perlu dihitung: masih ada di toko, atau sudah habis tetapi penjualannya belum dihitung.
     *
     * @return Collection<int, Product>
     */
    public function countableProducts(int $memberId): Collection
    {
        return Product::query()
            ->consigned()
            ->where('consignor_member_id', $memberId)
            ->where(fn ($query) => $query
                ->where('stock_quantity', '>', 0)
                ->orWhereIn('id', ConsignmentEntry::query()->uncounted()->where('member_id', $memberId)->select('product_id')))
            ->orderBy('name')
            ->get();
    }

    /**
     * Sisa menurut catatan: stok dikurangi penjualan offline yang melebihi stok. Bisa negatif bila ada titip masuk
     * yang belum dicatat.
     */
    public function systemQuantity(Product $product): int
    {
        return (int) $product->stock_quantity - $this->pendingShortfall((int) $product->id);
    }

    /**
     * @param  list<array{product_id: int|string, expected: int|string, shelf: mixed, expired?: mixed, damaged?: mixed, store_damaged?: mixed, lost?: mixed, returned?: mixed}>  $items  `expected` = catatan yang dilihat petugas (satuan dasar); lainnya seperti diketik.
     * @param  bool  $returnsPickedUp  Penitip langsung membawa pulang barang yang dikembalikan.
     *
     * @throws RuntimeException
     */
    public function record(Member $consignor, string $reason, array $items, User $actor, ?string $notes = null, bool $returnsPickedUp = false, ?string $idempotencyKey = null): ConsignmentCount
    {
        $cooperativeId = (int) $consignor->cooperative_id;
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_RECEIVE);
        $this->access->assertEnabled($cooperativeId);

        if (! array_key_exists($reason, ConsignmentCount::reasonLabels())) {
            throw new RuntimeException('Pilih alasan menghitung.');
        }

        $productIds = array_map(intval(...), array_column($items, 'product_id'));

        if ($productIds === [] || count($productIds) !== count(array_unique($productIds))) {
            throw new RuntimeException('Pilih barang yang dihitung, masing-masing satu kali.');
        }

        $count = DB::transaction(function () use ($consignor, $cooperativeId, $reason, $items, $productIds, $actor, $notes, $returnsPickedUp, $idempotencyKey): ConsignmentCount {
            // Urutan kunci sama dengan kasir: barang dulu, baru penitip.
            $products = Product::query()->consigned()->whereKey($productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $consignor = Member::withTrashed()->whereKey($consignor->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = ConsignmentCount::query()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $count = ConsignmentCount::create([
                'cooperative_id' => $cooperativeId,
                'store_id' => $this->access->officialStore($cooperativeId)->id,
                'member_id' => $consignor->id,
                'count_number' => NumberGenerator::generateConsignmentCountNumber($cooperativeId),
                'reason' => $reason,
                'counted_at' => now(),
                'counted_by' => $actor->id,
                'notes' => mb_substr(trim((string) $notes), 0, 500) ?: null,
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($items as $item) {
                $product = $products->get((int) $item['product_id']);

                if (! $product || (int) $product->consignor_member_id !== (int) $consignor->id) {
                    throw new RuntimeException('Ada barang yang bukan milik penitip ini. Pilih ulang barangnya.');
                }

                $this->countProduct($count, $product, $item, $actor, $returnsPickedUp);
            }

            return $count;
        }, ConcurrentUpdate::ATTEMPTS);

        if ($count->wasRecentlyCreated) {
            $this->journals->recordCount($count);
        }

        return $count->load('items.product');
    }

    /** @param  array<string, mixed>  $input */
    private function countProduct(ConsignmentCount $count, Product $product, array $input, User $actor, bool $returnsPickedUp): void
    {
        $shortfall = $this->pendingShortfall((int) $product->id);
        $system = (int) $product->stock_quantity - $shortfall;

        if ((int) $input['expected'] !== $system) {
            throw new RuntimeException("Catatan {$product->name} berubah saat Anda menghitung (sekarang ".ConsignmentQuantity::format($product, $system).'). Buka ulang formulirnya, lalu hitung lagi.');
        }

        $shelf = $this->quantity($product, $input['shelf'] ?? null, 'di rak');
        $causes = [];

        foreach (self::CAUSES as $key => $label) {
            $causes[$key] = $this->quantity($product, $input[$key] ?? 0, $label);
        }

        $missing = $system - $shelf;
        $explained = array_sum($causes);

        if ($missing > 0 && $explained !== $missing) {
            throw new RuntimeException(sprintf(
                '%s kurang %s dari catatan, tetapi sebab yang diisi berjumlah %s. Samakan dulu.',
                $product->name,
                ConsignmentQuantity::format($product, $missing),
                ConsignmentQuantity::format($product, $explained),
            ));
        }

        if ($missing <= 0 && $explained > 0) {
            throw new RuntimeException("{$product->name} tidak kurang dari catatan, jadi sebab kekurangannya harus kosong.");
        }

        $surplus = max(0, -$missing);
        $returned = $this->returnedQuantity($count, $product, $shelf, $input['returned'] ?? 0);
        $compensated = $causes['lost'] + $causes['store_damaged'];
        $compensation = $this->sales->currentPayable($product, $compensated);
        $surplusAmount = $this->sales->currentPayable($product, $surplus);
        $uncounted = ConsignmentEntry::query()->uncounted()->where('product_id', $product->id);

        $count->items()->create([
            'product_id' => $product->id,
            'system_quantity' => $system,
            'shelf_quantity' => $shelf,
            'expired_quantity' => $causes['expired'],
            'damaged_quantity' => $causes['damaged'],
            'store_damaged_quantity' => $causes['store_damaged'],
            'lost_quantity' => $causes['lost'],
            'surplus_quantity' => $surplus,
            'returned_quantity' => $returned,
            'sold_quantity' => (int) (clone $uncounted)->sum('quantity'),
            'sold_amount' => round((float) (clone $uncounted)->sum('amount'), 2),
            'compensation_amount' => $compensation,
            'surplus_amount' => $surplusAmount,
        ]);

        // Penjualan sampai hitungan ini boleh dibayar, termasuk yang melebihi stok.
        (clone $uncounted)->update(['count_id' => $count->id]);
        $this->recordEntry($count, $product, ConsignmentEntry::KIND_COMPENSATION, $compensated, $compensation);
        $this->recordEntry($count, $product, ConsignmentEntry::KIND_SURPLUS, -$surplus, -$surplusAmount);

        $this->moveStock($count, $product, $surplus - $shortfall, StockMovement::TYPE_ADJUSTMENT, $actor);
        $this->moveStock($count, $product, -$explained, StockMovement::TYPE_CONSIGN_LOSS, $actor);

        if ($returned > 0) {
            $this->returns->recordFromCount(
                $count,
                $product,
                $returned,
                $count->reason === ConsignmentCount::REASON_PERIOD_END ? ConsignmentReturn::REASON_UNSOLD : ConsignmentReturn::REASON_REQUESTED,
                $actor,
                $returnsPickedUp,
            );
        }
    }

    /** Akhir periode: semua yang tidak laku kembali ke penitip. Ambil uang lebih awal: hanya yang diminta penitip. */
    private function returnedQuantity(ConsignmentCount $count, Product $product, int $shelf, mixed $input): int
    {
        if ($count->reason === ConsignmentCount::REASON_PERIOD_END) {
            return $shelf;
        }

        if ($this->lacksExpiryDate($product)) {
            throw new RuntimeException("{$product->name} tidak punya tanggal kedaluwarsa, jadi haknya dibayar tiap akhir periode. Pilih alasan Akhir periode.");
        }

        $returned = $this->quantity($product, $input, 'dikembalikan');

        if ($returned > $shelf) {
            throw new RuntimeException("{$product->name} yang dikembalikan lebih banyak dari yang ada di rak.");
        }

        return $returned;
    }

    public function lacksExpiryDate(Product $product): bool
    {
        $latest = ConsignmentReceiptItem::query()
            ->where('product_id', $product->id)
            ->whereHas('receipt', fn ($query) => $query->whereNull('cancelled_at'))
            ->latest('id')
            ->first();

        return $latest !== null && $latest->expires_on === null;
    }

    private function recordEntry(ConsignmentCount $count, Product $product, string $kind, int $quantity, float $amount): void
    {
        if ($quantity === 0) {
            return;
        }

        ConsignmentEntry::create([
            'cooperative_id' => $count->cooperative_id,
            'member_id' => $count->member_id,
            'product_id' => $product->id,
            'kind' => $kind,
            'quantity' => $quantity,
            'amount' => $amount,
            'count_id' => $count->id,
            'occurred_at' => $count->counted_at,
        ]);
    }

    private function moveStock(ConsignmentCount $count, Product $product, int $delta, string $type, User $actor): void
    {
        if ($delta === 0) {
            return;
        }

        if ($delta > 0) {
            $this->fifo->returnToConsignmentLayer($product, null, $delta);
        } else {
            $this->fifo->consumeConsignmentLayers($product, -$delta, expiredFirst: true);
        }

        $product->increment('stock_quantity', $delta);
        $this->stockCard->record($product, $type, $delta, $count, $count->count_number, $actor);
    }

    /** Terjual offline melebihi stok dan belum dihitung, dikurangi yang sudah diretur pembeli. */
    private function pendingShortfall(int $productId): int
    {
        return (int) ConsignmentEntry::query()
            ->uncounted()
            ->where('product_id', $productId)
            ->whereIn('kind', [ConsignmentEntry::KIND_SALE, ConsignmentEntry::KIND_REVERSAL])
            ->whereNull('consignment_receipt_item_id')
            ->sum('quantity');
    }

    private function quantity(Product $product, mixed $input, string $label): int
    {
        $quantity = ConsignmentQuantity::fromInput($product, $input === null || $input === '' ? ($label === 'di rak' ? null : 0) : $input)
            ?? throw new RuntimeException("Jumlah {$product->name} {$label} belum benar.");

        if (ConsignmentQuantity::toPriceUnits($product, $quantity) > ConsignmentQuantity::MAX_PRICE_UNITS) {
            throw new RuntimeException("Jumlah {$product->name} {$label} terlalu besar. Periksa lagi angkanya.");
        }

        return $quantity;
    }
}
