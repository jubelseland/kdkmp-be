<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Helpers\NumberGenerator;
use App\Models\ConsignmentCountItem;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReceiptItem;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use App\Support\ConcurrentUpdate;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Titip masuk: penitip menyerahkan barang, stok titipan bertambah per setoran beserta tanggal kedaluwarsanya.
 * Tidak ada jurnal, karena barangnya tetap milik penitip.
 */
class ConsignmentReceivingService
{
    /** Makanan rumahan yang tahan lebih lama dari ini wajib punya nomor SPP-IRT. */
    public const PERMIT_FREE_SHELF_DAYS = 7;

    public function __construct(
        private readonly ConsignmentAccess $access,
        private readonly ProductFifoStockService $fifo,
        private readonly StockMovementService $stockCard,
    ) {}

    /**
     * @param  list<array{product_id: int|string, quantity: mixed, expires_on?: string|null}>  $lines  Jumlah seperti diketik: buah, atau kg untuk barang timbangan.
     *
     * @throws RuntimeException
     */
    public function receive(Supplier $supplier, array $lines, User $actor, ?string $notes = null, ?string $idempotencyKey = null): ConsignmentReceipt
    {
        $cooperativeId = (int) $supplier->cooperative_id;
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_RECEIVE);
        $this->access->assertEnabled($cooperativeId);

        if ($lines === []) {
            throw new RuntimeException('Isi barang yang dititipkan terlebih dahulu.');
        }

        return DB::transaction(function () use ($supplier, $cooperativeId, $lines, $actor, $notes, $idempotencyKey): ConsignmentReceipt {
            $products = Product::query()
                ->consigned()
                ->whereKey(array_map(intval(...), array_column($lines, 'product_id')))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $supplier = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();

            // Tombol simpan yang tertekan dua kali hanya menghasilkan satu titipan.
            if ($idempotencyKey !== null) {
                $existing = ConsignmentReceipt::query()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return $existing->load('items.product');
                }
            }

            $this->access->assertCanConsign($supplier, $cooperativeId);
            $products->load('consignmentTerm');

            $receipt = ConsignmentReceipt::create([
                'cooperative_id' => $cooperativeId,
                'store_id' => $this->access->officialStore($cooperativeId)->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => NumberGenerator::generateConsignmentReceiptNumber($cooperativeId),
                'received_at' => now(),
                'received_by' => $actor->id,
                'notes' => trim((string) $notes) ?: null,
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($lines as $line) {
                $this->receiveLine($receipt, $products->get((int) $line['product_id']), $line, $actor);
            }

            return $receipt->load('items.product');
        }, ConcurrentUpdate::ATTEMPTS);
    }

    /**
     * Batalkan titipan yang salah dicatat. Hanya selama barangnya masih utuh dan belum pernah dihitung.
     *
     * @throws RuntimeException
     */
    public function cancel(ConsignmentReceipt $receipt, string $reason, User $actor): ConsignmentReceipt
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_RECEIVE);
        $reason = trim($reason);

        if ($reason === '') {
            throw new RuntimeException('Tulis alasan pembatalannya.');
        }

        return DB::transaction(function () use ($receipt, $reason, $actor): ConsignmentReceipt {
            $items = ConsignmentReceiptItem::query()->where('consignment_receipt_id', $receipt->id)->orderBy('id')->get();
            $products = Product::query()->whereKey($items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $receipt = ConsignmentReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($receipt->isCancelled()) {
                throw new RuntimeException('Titipan ini sudah dibatalkan.');
            }

            foreach ($items as $item) {
                $product = $products->get($item->product_id);
                $layer = ProductStockLayer::query()->where('consignment_receipt_item_id', $item->id)->lockForUpdate()->first();

                if (! $layer || $layer->quantity_remaining !== $item->quantity || $this->wasCountedSince($receipt, $item)) {
                    throw new RuntimeException("Titipan ini tidak bisa dibatalkan karena {$product->name} sudah ada yang terjual atau sudah dihitung. Perbaiki saat menghitung sisanya.");
                }

                $layer->update(['quantity_remaining' => 0]);
                $product->decrement('stock_quantity', $item->quantity);
                $this->stockCard->record($product, StockMovement::TYPE_ADJUSTMENT, -$item->quantity, $receipt, $receipt->receipt_number, $actor, 'Titip masuk dibatalkan');
            }

            $receipt->update([
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => mb_substr($reason, 0, 500),
            ]);

            return $receipt;
        }, ConcurrentUpdate::ATTEMPTS);
    }

    /** @param  array{product_id: int|string, quantity: mixed, expires_on?: string|null}  $line */
    private function receiveLine(ConsignmentReceipt $receipt, ?Product $product, array $line, User $actor): void
    {
        if (! $product || (int) $product->supplier_id !== (int) $receipt->supplier_id) {
            throw new RuntimeException('Ada barang yang bukan milik penitip ini. Pilih ulang barangnya.');
        }

        if (! $product->is_active) {
            throw new RuntimeException("{$product->name} sedang dinonaktifkan. Aktifkan terlebih dahulu di menu Produk, bagian Barang Titipan.");
        }

        $term = $product->consignmentTerm ?? throw new RuntimeException("Harga {$product->name} belum diatur.");
        $quantity = ConsignmentQuantity::fromInput($product, $line['quantity'] ?? null);

        if ($quantity === null || $quantity < 1) {
            throw new RuntimeException("Jumlah {$product->name} belum benar.");
        }

        if (ConsignmentQuantity::toPriceUnits($product, $quantity) > ConsignmentQuantity::MAX_PRICE_UNITS) {
            throw new RuntimeException("Jumlah {$product->name} terlalu besar. Mohon periksa kembali.");
        }

        $item = $receipt->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'expires_on' => $this->expiryDate($product, $line['expires_on'] ?? null),
            'scheme' => $term->scheme,
            'scheme_value' => $term->value,
            'selling_price' => $product->selling_price,
            'payable_per_unit' => ConsignmentPricing::payable($term->scheme, (float) $term->value, (float) $product->selling_price, 1),
        ]);

        $product->increment('stock_quantity', $quantity);
        $this->fifo->addConsignmentLayer($product, $item);
        $this->stockCard->record($product, StockMovement::TYPE_CONSIGN_IN, $quantity, $receipt, $receipt->receipt_number, $actor);
    }

    private function expiryDate(Product $product, mixed $value): ?string
    {
        $category = $product->consignment_category;

        if ($value === null || $value === '') {
            if ($category->requiresExpiryDate()) {
                throw new RuntimeException("Tanggal kedaluwarsa {$product->name} belum diisi.");
            }

            return null;
        }

        try {
            $date = CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            throw new RuntimeException("Tanggal kedaluwarsa {$product->name} tidak dikenali.");
        }

        if ($date->lt(today())) {
            throw new RuntimeException("Tanggal kedaluwarsa {$product->name} sudah lewat, sehingga barang tidak dapat dititipkan.");
        }

        if ($category->isProcessedFood()
            && $date->gt(today()->addDays(self::PERMIT_FREE_SHELF_DAYS))
            && blank($product->food_permit_number)) {
            throw new RuntimeException("{$product->name} tahan lebih dari ".self::PERMIT_FREE_SHELF_DAYS.' hari, sehingga wajib memiliki nomor SPP-IRT. Isi nomornya di menu Produk, bagian Barang Titipan.');
        }

        return $date->toDateString();
    }

    private function wasCountedSince(ConsignmentReceipt $receipt, ConsignmentReceiptItem $item): bool
    {
        return ConsignmentCountItem::query()
            ->where('product_id', $item->product_id)
            ->where('created_at', '>=', $receipt->created_at)
            ->exists();
    }
}
