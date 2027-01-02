<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Enums\ConsignmentCategory;
use App\Helpers\NumberGenerator;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentReturn;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use App\Support\ConcurrentUpdate;
use App\Support\ConsignmentQuantity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Retur Konsinyasi: barang kembali ke penitip. Stok berkurang, hak penitip tidak berubah, dan tidak ada jurnal.
 */
class ConsignmentReturnService
{
    public function __construct(
        private readonly ConsignmentAccess $access,
        private readonly ProductFifoStockService $fifo,
        private readonly StockMovementService $stockCard,
    ) {}

    /**
     * Retur langsung, mis. dari kasir begitu barang mendekati kedaluwarsa.
     *
     * @param  mixed  $quantity  Seperti diketik: buah, atau kg untuk barang timbangan.
     *
     * @throws RuntimeException
     */
    public function record(Product $product, mixed $quantity, string $reason, User $actor, ?string $notes = null, bool $pickedUp = false): ConsignmentReturn
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_RETURN);
        $this->access->assertEnabled((int) $product->cooperative_id);

        if (! in_array($reason, [ConsignmentReturn::REASON_NEAR_EXPIRY, ConsignmentReturn::REASON_EXPIRED, ConsignmentReturn::REASON_REQUESTED], true)) {
            throw new RuntimeException('Pilih alasan retur.');
        }

        return DB::transaction(function () use ($product, $quantity, $reason, $actor, $notes, $pickedUp): ConsignmentReturn {
            $product = Product::query()->consigned()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $base = ConsignmentQuantity::fromInput($product, $quantity);

            if ($base === null || $base < 1) {
                throw new RuntimeException("Jumlah {$product->name} belum benar.");
            }

            $available = $reason === ConsignmentReturn::REASON_EXPIRED ? $this->expiredQuantity($product) : (int) $product->stock_quantity;

            if ($base > $available) {
                throw new RuntimeException(sprintf(
                    '%s yang %s hanya %s.',
                    $product->name,
                    $reason === ConsignmentReturn::REASON_EXPIRED ? 'sudah lewat tanggal' : 'ada di toko',
                    ConsignmentQuantity::format($product, $available),
                ));
            }

            return $this->store($product, $base, $reason, $actor, null, $notes, $pickedUp);
        }, ConcurrentUpdate::ATTEMPTS);
    }

    /** Dipanggil di dalam hitung sisa, yang sudah memeriksa izin dan mengunci barangnya. */
    public function recordFromCount(ConsignmentCount $count, Product $product, int $quantity, string $reason, User $actor, bool $pickedUp): ConsignmentReturn
    {
        return $this->store($product, $quantity, $reason, $actor, $count, null, $pickedUp);
    }

    /** Penitip sudah diberi tahu; batas ambil mulai dihitung dari hari ini. */
    public function markNotified(ConsignmentReturn $return, User $actor): ConsignmentReturn
    {
        return $this->change($return, $actor, function (ConsignmentReturn $return) use ($actor): array {
            if ($return->notified_at !== null) {
                throw new RuntimeException('Penitip sudah ditandai diberi tahu.');
            }

            return [
                'notified_at' => now(),
                'notified_by' => $actor->id,
                'pickup_deadline' => $return->product->consignment_category->isPickedUpSameDay()
                    ? today()
                    : today()->addDays(ConsignmentCategory::PICKUP_DAYS),
            ];
        });
    }

    public function markPickedUp(ConsignmentReturn $return, User $actor): ConsignmentReturn
    {
        return $this->change($return, $actor, fn (): array => $this->pickedUpBy($actor));
    }

    /** Dipanggil di dalam pembayaran, yang sudah memeriksa izin: penitip yang dibayar sekaligus mengambil barang returnya. */
    public function markPickedUpOnPayment(Supplier $supplier, User $actor): void
    {
        ConsignmentReturn::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', ConsignmentReturn::STATUS_WAITING)
            ->lockForUpdate()
            ->get()
            ->each(fn (ConsignmentReturn $return) => $return->update($this->pickedUpBy($actor)));
    }

    /** @return array<string, mixed> */
    private function pickedUpBy(User $actor): array
    {
        return [
            'status' => ConsignmentReturn::STATUS_PICKED_UP,
            'resolved_at' => now(),
            'resolved_by' => $actor->id,
        ];
    }

    /**
     * Keluarkan barang yang tidak diambil, tanpa ganti rugi. Makanan basah boleh setelah toko tutup hari itu,
     * lainnya setelah batas ambil lewat.
     */
    public function discard(ConsignmentReturn $return, User $actor): ConsignmentReturn
    {
        return $this->change($return, $actor, function (ConsignmentReturn $return) use ($actor): array {
            if (! $this->canDiscard($return)) {
                throw new RuntimeException($return->notified_at === null
                    ? 'Beri tahu penitip terlebih dahulu, lalu tandai Sudah diberi tahu.'
                    : 'Barang ini baru boleh dikeluarkan mulai '.$return->pickup_deadline->addDay()->format('d/m/Y').'.');
            }

            return [
                'status' => ConsignmentReturn::STATUS_DISCARDED,
                'resolved_at' => now(),
                'resolved_by' => $actor->id,
            ];
        });
    }

    public function canDiscard(ConsignmentReturn $return): bool
    {
        return $return->isWaiting() && (
            $return->product->consignment_category->isPickedUpSameDay()
            || ($return->pickup_deadline !== null && $return->pickup_deadline->lt(today()))
        );
    }

    /** @param  callable(ConsignmentReturn): array<string, mixed>  $attributes */
    private function change(ConsignmentReturn $return, User $actor, callable $attributes): ConsignmentReturn
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_RETURN);

        return DB::transaction(function () use ($return, $attributes): ConsignmentReturn {
            $return = ConsignmentReturn::query()->with('product')->whereKey($return->id)->lockForUpdate()->firstOrFail();

            if (! $return->isWaiting()) {
                throw new RuntimeException('Retur ini sudah selesai.');
            }

            $return->update($attributes($return));

            return $return;
        }, ConcurrentUpdate::ATTEMPTS);
    }

    private function store(Product $product, int $quantity, string $reason, User $actor, ?ConsignmentCount $count, ?string $notes, bool $pickedUp): ConsignmentReturn
    {
        $return = ConsignmentReturn::create([
            'cooperative_id' => $product->cooperative_id,
            'store_id' => $product->store_id,
            'supplier_id' => $product->supplier_id,
            'product_id' => $product->id,
            'count_id' => $count?->id,
            'return_number' => NumberGenerator::generateConsignmentReturnNumber((int) $product->cooperative_id),
            'quantity' => $quantity,
            'reason' => $reason,
            'status' => $pickedUp ? ConsignmentReturn::STATUS_PICKED_UP : ConsignmentReturn::STATUS_WAITING,
            'returned_at' => now(),
            'recorded_by' => $actor->id,
            'resolved_at' => $pickedUp ? now() : null,
            'resolved_by' => $pickedUp ? $actor->id : null,
            'notes' => mb_substr(trim((string) $notes), 0, 500) ?: null,
        ]);

        $this->fifo->consumeConsignmentLayers($product, $quantity, expiredFirst: true);
        $product->decrement('stock_quantity', $quantity);
        $this->stockCard->record($product, StockMovement::TYPE_CONSIGN_RETURN, -$quantity, $return, $return->return_number, $actor, ConsignmentReturn::reasonLabels()[$reason]);

        return $return;
    }

    private function expiredQuantity(Product $product): int
    {
        return (int) ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->whereHas('consignmentReceiptItem', fn ($query) => $query->where('expires_on', '<', today()->toDateString()))
            ->sum('quantity_remaining');
    }
}
