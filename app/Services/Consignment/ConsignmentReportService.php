<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Models\ConsignmentCountItem;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentReceiptItem;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductStockLayer;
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
     * @return Builder<Member>
     */
    public function consignors(int $cooperativeId): Builder
    {
        $entries = fn (): Builder => ConsignmentEntry::query()->unpaid()->whereColumn('consignment_entries.member_id', 'members.id');
        $stocked = fn (): Builder => Product::query()->consigned()->where('stock_quantity', '>', 0)->whereColumn('products.consignor_member_id', 'members.id');

        return Member::query()
            ->withTrashed()
            ->with(['consignedProducts' => fn ($query) => $query->where('stock_quantity', '>', 0)->orderBy('name')])
            ->where('members.cooperative_id', $cooperativeId)
            ->where(fn ($query) => $query->whereExists($stocked()->toBase())->orWhereExists($entries()->toBase()))
            ->select('members.*')
            ->selectSub($entries()->selectRaw('COALESCE(SUM(amount), 0)'), 'unpaid_amount')
            ->selectSub($entries()->whereNotNull('count_id')->selectRaw('COALESCE(SUM(amount), 0)'), 'payable_amount')
            ->selectSub(
                DB::table('consignment_counts')->whereColumn('consignment_counts.member_id', 'members.id')->selectRaw('MAX(counted_at)'),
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
            ->with('product.consignor')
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
     * atau sejak titip masuk pertama sesudahnya.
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
        $receipts = ConsignmentReceiptItem::query()
            ->whereIn('product_id', $products->keys())
            ->whereHas('receipt', fn ($query) => $query->whereNull('cancelled_at'))
            ->with('receipt')
            ->orderBy('id')
            ->get()
            ->groupBy('product_id');
        $dates = [];

        foreach ($products as $id => $product) {
            $last = $lastCounts->get($id);

            // Sisa hanya tertinggal bila penitip mengambil uang lebih awal; akhir periodenya sendiri belum dihitung.
            if ($last && $last->shelf_quantity > $last->returned_quantity) {
                $dates[$id] = $product->consignment_category->periodEndAfter($last->consignmentCount->counted_at, false);

                continue;
            }

            $countedAt = $last?->consignmentCount->counted_at;
            $first = ($receipts->get($id) ?? collect())
                ->first(fn (ConsignmentReceiptItem $item): bool => $countedAt === null || $item->receipt->received_at->gte($countedAt));

            if ($first) {
                $dates[$id] = $product->consignment_category->periodEndAfter($first->receipt->received_at, false);
            } elseif ($countedAt) {
                $dates[$id] = $product->consignment_category->periodEndAfter($countedAt, true);
            }
        }

        return $dates;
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
