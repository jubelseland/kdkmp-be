<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Enums\ConsignmentCountTiming;
use App\Models\ConsignmentCountItem;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentReturn;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Supplier;
use App\Support\AccountCodes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Angka untuk laporan dan peringatan titipan. Hanya membaca. */
class ConsignmentReportService
{
    /**
     * Penitip yang masih punya barang di toko atau hak yang belum dibayar.
     *
     * Kolom tambahan: product_count, unpaid_amount, payable_amount, last_counted_at.
     *
     * @return Builder<Supplier>
     */
    public function consignors(int $cooperativeId): Builder
    {
        $entries = fn (): Builder => ConsignmentEntry::query()->unpaid()->whereColumn('consignment_entries.supplier_id', 'suppliers.id');
        $stocked = fn (): Builder => Product::query()->consigned()->where('stock_quantity', '>', 0)->whereColumn('products.supplier_id', 'suppliers.id');

        return Supplier::query()
            ->with(['member', 'consignedProducts' => fn ($query) => $query->where('stock_quantity', '>', 0)->orderBy('name')])
            ->where('suppliers.cooperative_id', $cooperativeId)
            ->where(fn ($query) => $query->whereExists($stocked()->toBase())->orWhereExists($entries()->toBase()))
            ->select('suppliers.*')
            ->selectSub($entries()->selectRaw('COALESCE(SUM(amount), 0)'), 'unpaid_amount')
            ->selectSub($entries()->whereNotNull('count_id')->selectRaw('COALESCE(SUM(amount), 0)'), 'payable_amount')
            ->selectSub(
                DB::table('consignment_counts')->whereColumn('consignment_counts.supplier_id', 'suppliers.id')->selectRaw('MAX(counted_at)'),
                'last_counted_at',
            );
    }

    /**
     * Setoran yang sudah masuk masa peringatan atau lewat tanggal, dan masih ada barangnya. Terdekat lebih dulu.
     *
     * @return Collection<int, array{product: Product, expires_on: CarbonImmutable, days_left: int, quantity: int}>
     */
    public function nearExpiry(int $cooperativeId): Collection
    {
        return ProductStockLayer::query()
            ->where('product_stock_layers.cooperative_id', $cooperativeId)
            ->where('quantity_remaining', '>', 0)
            ->join('consignment_receipt_items as item', 'item.id', '=', 'product_stock_layers.consignment_receipt_item_id')
            ->join('products', 'products.id', '=', 'product_stock_layers.product_id')
            ->whereNull('products.deleted_at')
            ->whereNotNull('item.expires_on')
            ->whereRaw('item.expires_on <= DATE_ADD(?, INTERVAL products.expiry_alert_days DAY)', [today()->toDateString()])
            ->orderBy('item.expires_on')
            ->orderBy('product_stock_layers.id')
            ->select('product_stock_layers.*', 'item.expires_on as expiry_date')
            ->with('product.supplier')
            ->get()
            ->map(function (ProductStockLayer $layer): array {
                $expiresOn = CarbonImmutable::parse($layer->expiry_date);

                return [
                    'product' => $layer->product,
                    'expires_on' => $expiresOn,
                    'days_left' => (int) CarbonImmutable::today()->diffInDays($expiresOn, false),
                    'quantity' => (int) $layer->quantity_remaining,
                ];
            })
            ->toBase();
    }

    /** Peringatan satu kalimat untuk kasir dan daftar barang titipan; null bila tidak ada yang perlu diperhatikan. */
    public function nearExpiryNotice(int $cooperativeId): ?string
    {
        $nearest = $this->nearExpiry($cooperativeId)->unique(fn (array $row): int => $row['product']->id)->values();

        if ($nearest->isEmpty()) {
            return null;
        }

        $names = $nearest->take(3)->map(fn (array $row): string => $row['product']->name.' ('.match (true) {
            $row['days_left'] < 0 => 'sudah lewat',
            $row['days_left'] === 0 => 'hari ini',
            default => $row['days_left'].' hari lagi',
        }.')')->implode(', ');
        $others = $nearest->count() - 3;

        return "Titipan mendekati kedaluwarsa: {$names}".($others > 0 ? ", dan {$others} barang lain" : '').'. Cek tanggal di kemasannya, pisahkan, lalu catat lewat Retur titipan.';
    }

    /**
     * Kapan tiap barang harus dihitung: akhir periode menurut jenisnya, sejak hitungan terakhir yang menyisakan barang
     * atau sejak titip masuk pertama sesudahnya. Barang yang masuk di hari terakhir ikut periode berikutnya, kecuali
     * makanan basah yang dihitung hari itu juga.
     *
     * @param  iterable<Product>  $products
     * @return array<int, CarbonImmutable> Menurut nomor produk; barang yang belum pernah dititipkan tidak ada di sini.
     */
    public function countDueDates(iterable $products): array
    {
        $products = collect($products)->keyBy('id');
        $lastCounts = ConsignmentCountItem::query()
            ->whereIn('id', ConsignmentCountItem::query()->whereIn('product_id', $products->keys())->groupBy('product_id')->selectRaw('MAX(id)'))
            ->with('consignmentCount')
            ->get()
            ->keyBy('product_id');
        $firstReceipts = $this->firstReceiptsSinceLastCount($products->keys());
        $dates = [];

        foreach ($products as $id => $product) {
            $category = $product->consignment_category;
            $last = $lastCounts->get($id);
            // Sisa hanya tertinggal bila penitip mengambil uang lebih awal; akhir periodenya sendiri belum dihitung.
            $openedAt = $last && $last->shelf_quantity > $last->returned_quantity
                ? $last->consignmentCount->counted_at
                : $firstReceipts->get($id);

            if ($openedAt) {
                $dates[$id] = $category->periodEndAfter(CarbonImmutable::parse($openedAt), ! $category->isCountedDaily());
            } elseif ($last) {
                $dates[$id] = $category->periodEndAfter($last->consignmentCount->counted_at, true);
            }
        }

        return $dates;
    }

    /**
     * Yang perlu dikerjakan hari ini, satu baris per penitip: barang yang waktunya dihitung, makanan basah yang dihitung
     * saat toko tutup, hak yang siap dibayar, dan retur yang belum diambil.
     *
     * @return Collection<int, array{supplier: Supplier, due: int, closing: int, payable: float, returns: int}>
     */
    public function tasks(int $cooperativeId): Collection
    {
        $products = ConsignmentCountService::countable()
            ->where('cooperative_id', $cooperativeId)
            ->get(['id', 'supplier_id', 'consignment_category']);
        $dueDates = $this->countDueDates($products);
        $toCount = $products
            ->groupBy('supplier_id')
            ->map(fn (Collection $goods): Collection => $goods->countBy(
                fn (Product $product): string => ConsignmentCountTiming::for($product->consignment_category, $dueDates[$product->id] ?? null)->value,
            ));
        $payable = ConsignmentEntry::query()
            ->payable()
            ->where('cooperative_id', $cooperativeId)
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, SUM(amount) as total')
            ->having('total', '>', 0)
            ->pluck('total', 'supplier_id');
        $returns = ConsignmentReturn::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('status', ConsignmentReturn::STATUS_WAITING)
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, COUNT(*) as total')
            ->pluck('total', 'supplier_id');

        return Supplier::query()
            ->with('member')
            ->whereKey($toCount->keys()->merge($payable->keys())->merge($returns->keys())->unique())
            ->orderBy('name')
            ->get()
            ->map(fn (Supplier $supplier): array => [
                'supplier' => $supplier,
                'due' => (int) $toCount->get($supplier->id)?->get(ConsignmentCountTiming::Due->value),
                'closing' => (int) $toCount->get($supplier->id)?->get(ConsignmentCountTiming::AtClosing->value),
                'payable' => (float) $payable->get($supplier->id),
                'returns' => (int) $returns->get($supplier->id),
            ])
            ->toBase()
            ->filter(fn (array $task): bool => $task['due'] + $task['closing'] + $task['returns'] > 0 || $task['payable'] > 0)
            ->sortBy(fn (array $task): int => match (true) {
                $task['due'] > 0 => 1,
                $task['payable'] > 0 => 2,
                $task['returns'] > 0 => 3,
                default => 4,
            })
            ->values();
    }

    /**
     * Titip masuk pertama sesudah hitungan terakhir tiap barang.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, string> Menurut nomor produk.
     */
    private function firstReceiptsSinceLastCount(Collection $productIds): Collection
    {
        $lastCounts = DB::table('consignment_count_items as item')
            ->join('consignment_counts as counts', 'counts.id', '=', 'item.consignment_count_id')
            ->whereIn('item.product_id', $productIds)
            ->groupBy('item.product_id')
            ->selectRaw('item.product_id, MAX(counts.counted_at) as counted_at');

        return DB::table('consignment_receipt_items as item')
            ->join('consignment_receipts as receipt', 'receipt.id', '=', 'item.consignment_receipt_id')
            ->leftJoinSub($lastCounts, 'last_count', 'last_count.product_id', '=', 'item.product_id')
            ->whereIn('item.product_id', $productIds)
            ->whereNull('receipt.cancelled_at')
            ->where(fn ($query) => $query
                ->whereNull('last_count.counted_at')
                ->orWhereColumn('receipt.received_at', '>=', 'last_count.counted_at'))
            ->groupBy('item.product_id')
            ->selectRaw('item.product_id, MIN(receipt.received_at) as received_at')
            ->pluck('received_at', 'product_id');
    }

    /**
     * Saldo akun 2107 di pembukuan dibandingkan dengan hak penitip yang belum dibayar. Jurnal yang belum diposting
     * ikut dihitung dan ditampilkan terpisah.
     *
     * @return array{ledger: float, draft: float, unpaid: float, difference: float}
     */
    public function reconciliation(int $cooperativeId): array
    {
        $balance = fn (?string $status): float => round((float) DB::table('journal_entry_details as detail')
            ->join('journal_entries as journal', 'journal.id', '=', 'detail.journal_entry_id')
            ->join('chart_of_accounts as account', 'account.id', '=', 'detail.chart_of_account_id')
            ->where('journal.cooperative_id', $cooperativeId)
            ->whereNull('journal.deleted_at')
            ->where('account.code', AccountCodes::UTANG_KONSINYASI)
            ->when($status, fn ($query) => $query->where('journal.status', $status))
            ->selectRaw('COALESCE(SUM(detail.credit_amount - detail.debit_amount), 0) as balance')
            ->value('balance'), 2);

        $ledger = $balance(null);
        $unpaid = round((float) ConsignmentEntry::query()->unpaid()->where('cooperative_id', $cooperativeId)->sum('amount'), 2);

        return [
            'ledger' => $ledger,
            'draft' => $balance('draft'),
            'unpaid' => $unpaid,
            'difference' => round($ledger - $unpaid, 2),
        ];
    }
}
