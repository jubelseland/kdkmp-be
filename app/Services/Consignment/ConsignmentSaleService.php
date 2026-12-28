<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Models\ConsignmentEntry;
use App\Models\ConsignmentTerm;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductFifoStockService;
use App\Services\StockMovementService;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use App\Support\ConsignmentSalePlan;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Hak penitip dari penjualan di kasir.
 *
 * Hak dihitung dari harga jual normal dan dikunci saat barang terjual. Harga anggota, harga bertingkat, dan diskon
 * hanya mengurangi bagian koperasi. Retur, pembatalan, dan penghapusan transaksi menulis baris pembalik.
 */
class ConsignmentSaleService
{
    public function __construct(
        private readonly ProductFifoStockService $fifo,
        private readonly StockMovementService $stockCard,
    ) {}

    /**
     * Hitung hak penitip tiap baris titipan dan bagi diskon transaksinya: barang koperasi menanggung lebih dulu,
     * sisanya diambil dari bagian koperasi pada barang titipan.
     *
     * @param  list<array{product: Product|null, product_unit_id: int|null, factor: int, quantity: int, subtotal: float}>  $lines  Subtotal setelah diskon per barang; product boleh null untuk barang koperasi.
     */
    public function plan(array $lines, float $discount, ?CarbonInterface $soldAt = null): ConsignmentSalePlan
    {
        $consigned = array_filter($lines, fn (array $line): bool => (bool) $line['product']?->is_consignment);

        if ($consigned === []) {
            return new ConsignmentSalePlan;
        }

        $terms = $this->termsAt(array_map(fn (array $line): int => (int) $line['product']->id, $consigned), $soldAt);
        $payables = [];
        $rejection = null;

        foreach ($consigned as $index => $line) {
            $product = $line['product'];
            $payables[$index] = $this->payable($terms[$product->id] ?? null, $line);

            if ($line['subtotal'] < $payables[$index]) {
                $rejection ??= sprintf(
                    'Diskon %s terlalu besar. Paling murah Rp%s untuk %s, karena itu hak penitip.',
                    $product->name,
                    $this->rupiah($payables[$index]),
                    ConsignmentQuantity::format($product, $line['factor'] * $line['quantity']),
                );
            }
        }

        $shared = ConsignmentPricing::allocateDiscount(
            array_map(fn (array $line, int $index): array => [
                'subtotal' => (float) $line['subtotal'],
                'payable' => $payables[$index] ?? null,
            ], $lines, array_keys($lines)),
            $discount,
        );

        if ($shared['excess'] > 0) {
            $rejection ??= sprintf(
                'Diskon terlalu besar. Paling banyak Rp%s untuk belanja ini, supaya hak penitip tidak berkurang.',
                $this->rupiah(floor($discount - $shared['excess'])),
            );
        }

        $plan = [];
        $excess = $shared['excess'];

        foreach (array_keys($lines) as $position => $index) {
            if (! isset($payables[$index])) {
                continue;
            }

            // Kelebihan diskon hanya bisa terjadi pada penjualan offline yang sudah telanjur dibayar pembeli.
            $gross = round((float) $lines[$index]['subtotal'] - $shared['allocations'][$position], 2);
            $overrun = min($excess, $gross);
            $excess = round($excess - $overrun, 2);
            $plan[$index] = ['payable' => $payables[$index], 'gross' => round($gross - $overrun, 2)];
        }

        return new ConsignmentSalePlan($plan, $rejection);
    }

    /** Hak penitip untuk sejumlah barang (satuan dasar) menurut harga yang berlaku sekarang. */
    public function currentPayable(Product $product, int $quantity): float
    {
        if ($quantity <= 0) {
            return 0.0;
        }

        return $this->payable($this->termsAt([$product->id], null)[$product->id] ?? null, [
            'product' => $product, 'product_unit_id' => null, 'factor' => 1, 'quantity' => $quantity, 'subtotal' => 0.0,
        ]);
    }

    /**
     * Kunci barang titipan yang akan dijual, selalu urut nomor produk supaya tidak saling menunggu dengan hitung sisa.
     *
     * @param  array<int, int|string>  $productIds
     */
    public function lockProducts(array $productIds): void
    {
        Product::query()->consigned()->whereKey($productIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** Sisa yang masih boleh dijual: setoran yang sudah lewat tanggal tidak dihitung. */
    public function sellableQuantity(Product $product): int
    {
        return $this->sellableQuantities(new Collection([$product]))[$product->id];
    }

    /**
     * @param  iterable<Product>  $products
     * @return array<int, int> Sisa yang boleh dijual menurut nomor produk.
     */
    public function sellableQuantities(iterable $products): array
    {
        $products = collect($products)->keyBy('id');
        $expired = ProductStockLayer::query()
            ->whereIn('product_id', $products->filter->is_consignment->keys())
            ->whereHas('consignmentReceiptItem', fn ($query) => $query->where('expires_on', '<', today()->toDateString()))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity_remaining) as quantity')
            ->pluck('quantity', 'product_id');

        return $products
            ->map(fn (Product $product): int => max(0, (int) $product->stock_quantity - (int) ($expired[$product->id] ?? 0)))
            ->all();
    }

    /** @throws RuntimeException */
    public function assertSellable(Product $product, int $quantity): void
    {
        $sellable = $this->sellableQuantity($product);

        if ($quantity <= $sellable) {
            return;
        }

        throw new RuntimeException(match (true) {
            $sellable > 0 => "{$product->name} yang masih bisa dijual tinggal ".ConsignmentQuantity::format($product, $sellable).'.',
            $product->stock_quantity > 0 => "{$product->name} tidak bisa dijual karena semua sisanya sudah lewat tanggal kedaluwarsa. Kembalikan ke penitip lewat Retur titipan.",
            default => "Stok {$product->name} habis.",
        });
    }

    /**
     * Catat hak penitip untuk satu baris penjualan, satu catatan per setoran asal barangnya.
     *
     * @param  array{payable: float, gross: float}  $line  Dari `plan()`.
     * @param  list<array{receipt_item_id: int|null, quantity: int}>  $batches  Setoran yang terpakai.
     * @param  int  $shortfall  Terjual offline melebihi stok; asal setorannya belum diketahui sampai barangnya dihitung.
     */
    public function record(PosTransactionDetail $detail, Product $product, array $line, array $batches, CarbonInterface $soldAt, int $shortfall = 0, ?int $countId = null): void
    {
        if ($shortfall > 0) {
            $batches[] = ['receipt_item_id' => null, 'quantity' => $shortfall];
        }

        $quantities = array_column($batches, 'quantity');
        $gross = ConsignmentPricing::split($line['gross'], $quantities);
        $payable = ConsignmentPricing::split($line['payable'], $quantities);

        foreach ($batches as $position => $batch) {
            ConsignmentEntry::create([
                'cooperative_id' => $product->cooperative_id,
                'member_id' => $product->consignor_member_id,
                'product_id' => $product->id,
                'kind' => ConsignmentEntry::KIND_SALE,
                'quantity' => $batch['quantity'],
                'gross_amount' => $gross[$position],
                'amount' => $payable[$position],
                'cooperative_share' => round($gross[$position] - $payable[$position], 2),
                'consignment_receipt_item_id' => $batch['receipt_item_id'],
                'pos_transaction_id' => $detail->pos_transaction_id,
                'pos_transaction_detail_id' => $detail->id,
                'count_id' => $countId,
                'occurred_at' => $soldAt,
            ]);
        }
    }

    /**
     * Transaksi diretur, dibatalkan, atau dihapus: hak penitip dibalik dan barangnya kembali ke setoran asalnya.
     * Hak yang sudah dihitung atau dibayar menjadi potongan pada pembayaran berikutnya. Aman dipanggil berulang.
     *
     * @return list<int> Nomor produk titipan di transaksi ini, yang stoknya tidak perlu diurus lagi oleh pemanggil.
     */
    public function reverse(PosTransaction $transaction, string $movementType): array
    {
        $entries = $this->activeSales($transaction);
        $productIds = ConsignmentEntry::query()->where('pos_transaction_id', $transaction->id)->distinct()->pluck('product_id')->all();
        $products = Product::withTrashed()->whereKey($entries->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($entries as $entry) {
            $product = $products->get($entry->product_id);

            ConsignmentEntry::create([
                ...$entry->only([
                    'cooperative_id', 'member_id', 'product_id', 'consignment_receipt_item_id',
                    'pos_transaction_id', 'pos_transaction_detail_id', 'count_id',
                ]),
                'kind' => ConsignmentEntry::KIND_REVERSAL,
                'quantity' => -$entry->quantity,
                'gross_amount' => -(float) $entry->gross_amount,
                'amount' => -(float) $entry->amount,
                'cooperative_share' => -(float) $entry->cooperative_share,
                'reversal_of_id' => $entry->id,
                'occurred_at' => now(),
            ]);

            // Terjual melebihi stok dan belum dihitung: stoknya belum pernah dikurangi, jadi tidak ada yang dikembalikan.
            if ($entry->consignment_receipt_item_id === null && $entry->count_id === null) {
                continue;
            }

            $product->increment('stock_quantity', $entry->quantity);
            $this->fifo->returnToConsignmentLayer($product, $entry->consignment_receipt_item_id, $entry->quantity);
            $this->recordMovement($product, $movementType, $entry->quantity, $transaction);
        }

        return array_map(intval(...), $productIds);
    }

    /**
     * Transaksi yang sudah dibalik aktif lagi: stoknya diambil ulang dan haknya dicatat lagi sebesar yang dulu dikunci.
     *
     * @return list<int> Nomor produk titipan di transaksi ini.
     *
     * @throws RuntimeException bila stok titipannya sudah tidak cukup
     */
    public function reapply(PosTransaction $transaction): array
    {
        $sales = ConsignmentEntry::query()
            ->where('pos_transaction_id', $transaction->id)
            ->where('kind', ConsignmentEntry::KIND_SALE)
            ->orderByDesc('id')
            ->get();

        if ($sales->isEmpty()) {
            return [];
        }

        $productIds = array_map(intval(...), $sales->pluck('product_id')->unique()->values()->all());

        if ($this->activeSales($transaction)->isNotEmpty()) {
            return $productIds;
        }

        $products = Product::query()->whereKey($productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $details = PosTransactionDetail::query()->whereKey($sales->pluck('pos_transaction_detail_id')->unique())->orderBy('id')->get();

        foreach ($details as $detail) {
            $product = $products->get($detail->product_id) ?? throw new RuntimeException("Barang titipan {$detail->product_name} sudah tidak ada.");
            $quantity = (int) $detail->quantity * max(1, (int) $detail->conversion_factor);
            $line = $this->lastLockedAmounts($sales->where('pos_transaction_detail_id', $detail->id), $quantity);
            $batches = $this->fifo->consumeFifoLayers($product, $quantity)['batches'];

            $product->decrement('stock_quantity', $quantity);
            $this->recordMovement($product, StockMovement::TYPE_RESTORE, -$quantity, $transaction);
            $this->record($detail, $product, $line, $batches, now());
        }

        return $productIds;
    }

    /**
     * Baris yang tidak boleh diretur pembeli: barangnya sudah lewat tanggal kedaluwarsa dan dibeli lebih dari sehari lalu.
     *
     * @return array<int, string> Nama barang menurut nomor baris transaksi.
     */
    public function unreturnableLines(PosTransaction $transaction): array
    {
        if ($transaction->transaction_date->copy()->startOfDay()->gt(today()->subDays(2))) {
            return [];
        }

        return $this->activeSales($transaction)
            ->load(['receiptItem', 'product:id,name'])
            ->filter(fn (ConsignmentEntry $entry): bool => (bool) $entry->receiptItem?->isExpired())
            ->mapWithKeys(fn (ConsignmentEntry $entry): array => [(int) $entry->pos_transaction_detail_id => (string) $entry->product?->name])
            ->all();
    }

    public function hasConsignedGoods(PosTransaction $transaction): bool
    {
        return ConsignmentEntry::query()->where('pos_transaction_id', $transaction->id)->exists();
    }

    /**
     * Hak dan uang pembeli per baris titipan yang masih berlaku di transaksi ini.
     *
     * @return array<int, array{payable: float, gross: float, quantity: int, count_id: int|null, batches: list<array{receipt_item_id: int|null, quantity: int}>}> Menurut nomor baris transaksi.
     */
    public function lockedAmounts(PosTransaction $transaction): array
    {
        return $this->activeSales($transaction)
            ->groupBy('pos_transaction_detail_id')
            ->map(fn (Collection $entries): array => [
                'payable' => round((float) $entries->sum('amount'), 2),
                'gross' => round((float) $entries->sum('gross_amount'), 2),
                'quantity' => (int) $entries->sum('quantity'),
                'count_id' => $entries->first()->count_id,
                'batches' => $entries->map(fn (ConsignmentEntry $entry): array => [
                    'receipt_item_id' => $entry->consignment_receipt_item_id,
                    'quantity' => $entry->quantity,
                ])->values()->all(),
            ])
            ->all();
    }

    /**
     * Barang titipan yang tidak ikut diretur pindah ke struk pengganti, dari setoran yang sama dan dengan hak yang
     * sebanding. Dipanggil setelah struk asalnya diretur dan baris penggantinya dibuat.
     *
     * @param  array{payable: float, gross: float}  $line
     * @param  array{count_id: int|null, batches: list<array{receipt_item_id: int|null, quantity: int}>}  $locked  Dari `lockedAmounts()` sebelum diretur.
     */
    public function carryOver(PosTransactionDetail $detail, Product $product, array $line, array $locked, CarbonInterface $soldAt): void
    {
        $remaining = (int) $detail->quantity * max(1, (int) $detail->conversion_factor);
        $batches = [];

        foreach ($locked['batches'] as $batch) {
            $quantity = min($remaining, $batch['quantity']);

            if ($quantity <= 0) {
                break;
            }

            $remaining -= $quantity;
            $batches[] = ['receipt_item_id' => $batch['receipt_item_id'], 'quantity' => $quantity];

            // Terjual melebihi stok dan belum dihitung: stoknya memang tidak pernah berkurang.
            if ($batch['receipt_item_id'] === null && $locked['count_id'] === null) {
                $product->increment('stock_quantity', $quantity);
                $this->stockCard->record($product, StockMovement::TYPE_ADJUSTMENT, $quantity, $detail->posTransaction, $detail->posTransaction->transaction_number, null, 'Penjualan offline melebihi stok');
            } else {
                $this->fifo->takeFromConsignmentLayer($product, $batch['receipt_item_id'], $quantity);
            }
        }

        $this->record($detail, $product, $line, $batches, $soldAt, countId: $locked['count_id']);
    }

    /** @return Collection<int, ConsignmentEntry> */
    private function activeSales(PosTransaction $transaction): Collection
    {
        return ConsignmentEntry::query()
            ->where('pos_transaction_id', $transaction->id)
            ->where('kind', ConsignmentEntry::KIND_SALE)
            ->whereDoesntHave('reversal')
            ->orderBy('id')
            ->get();
    }

    /**
     * Satu baris transaksi bisa punya beberapa angkatan catatan bila pernah dipulihkan; semuanya bernilai sama.
     *
     * @param  Collection<int, ConsignmentEntry>  $sales  Terbaru lebih dulu.
     * @return array{payable: float, gross: float}
     */
    private function lastLockedAmounts(Collection $sales, int $quantity): array
    {
        $line = ['payable' => 0.0, 'gross' => 0.0];

        foreach ($sales as $entry) {
            if ($quantity <= 0) {
                break;
            }

            $quantity -= $entry->quantity;
            $line['payable'] = round($line['payable'] + (float) $entry->amount, 2);
            $line['gross'] = round($line['gross'] + (float) $entry->gross_amount, 2);
        }

        return $line;
    }

    /** @param  array{product: Product, product_unit_id: int|null, factor: int, quantity: int, subtotal: float}  $line */
    private function payable(?ConsignmentTerm $term, array $line): float
    {
        $product = $line['product'];

        if (! $term) {
            throw new RuntimeException("Harga titipan {$product->name} belum diatur.");
        }

        $priceUnits = ConsignmentQuantity::toPriceUnits($product, $line['factor'] * $line['quantity']);
        $normalAmount = $product->is_weighed
            ? (float) $term->selling_price * $priceUnits
            : ($term->normalPriceForUnit($line['product_unit_id']) ?? (float) $term->selling_price * $line['factor']) * $line['quantity'];

        return ConsignmentPricing::payable($term->scheme, (float) $term->value, $normalAmount, $priceUnits);
    }

    /**
     * Kesepakatan yang berlaku pada saat penjualan. Transaksi offline bisa lebih tua dari perubahan harga terakhir.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, ConsignmentTerm>
     */
    private function termsAt(array $productIds, ?CarbonInterface $soldAt): array
    {
        return ConsignmentTerm::query()
            ->whereIn('product_id', array_unique($productIds))
            ->orderBy('id')
            ->get()
            ->groupBy('product_id')
            ->map(fn (Collection $terms): ConsignmentTerm => ($soldAt === null
                ? $terms->last()
                : $terms->filter(fn (ConsignmentTerm $term): bool => $term->effective_from->lte($soldAt))->last()) ?? $terms->first())
            ->all();
    }

    private function recordMovement(Product $product, string $type, int $delta, PosTransaction $transaction): void
    {
        $actor = Auth::user();

        $this->stockCard->record(
            $product,
            $type,
            $delta,
            $transaction,
            $transaction->transaction_number,
            $actor instanceof User ? $actor : ($transaction->cashier_id ? (int) $transaction->cashier_id : null),
        );
    }

    private function rupiah(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
