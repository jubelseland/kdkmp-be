<?php

namespace App\Services;

use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Consignment\ConsignmentSaleService;
use App\Support\ConcurrentUpdate;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menyimpan transaksi tunai yang dibuat di kasir offline sebagai transaksi POS resmi.
 *
 * Penjualan sudah terjadi di toko, jadi harga yang dibebankan kasir dipakai apa adanya dan selisih dengan
 * master hanya dicatat. Stok yang kurang tidak menolak transaksi: stok dikosongkan dan pengelola diberi catatan,
 * sebab lapisan FIFO tidak boleh bernilai minus. Kirim ulang UUID yang sama mengembalikan transaksi yang ada.
 */
class PosOfflineSyncService
{
    /**
     * @param  array<string, mixed>  $data  Hasil validasi StorePosOfflineTransactionRequest.
     * @return array{transaction: PosTransaction, duplicate: bool}
     *
     * @throws RuntimeException Pesan ditulis untuk kasir; transaksi tidak diterima.
     */
    public function store(User $user, array $data): array
    {
        $cooperativeId = (int) $user->cooperative_id;

        $result = NumberGenerator::withPosTransactionLock($cooperativeId, function () use ($user, $data, $cooperativeId): array {
            $existing = PosTransaction::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('offline_uuid', $data['uuid'])
                ->first();

            if ($existing) {
                return ['transaction' => $existing, 'duplicate' => true];
            }

            return ['transaction' => $this->create($user, $data, $cooperativeId), 'duplicate' => false];
        });

        if (! $result['duplicate']) {
            $this->recordJournal($result['transaction']);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(User $user, array $data, int $cooperativeId): PosTransaction
    {
        $store = Store::official()->where('cooperative_id', $cooperativeId)->first();

        if (! $store) {
            throw new RuntimeException('Toko official koperasi belum diset.');
        }

        $paymentMethod = PaymentMethod::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->forCashier()
            ->find($data['payment_method_id']);

        // Metode otomatis (gateway) butuh server saat bayar, jadi hanya tunai dan metode manual yang diterima.
        // Belanja kredit butuh cek limit anggota saat bayar, jadi ditolak untuk kasir offline.
        if (! $paymentMethod || ! $paymentMethod->isManual() || $paymentMethod->isMemberCredit()) {
            throw new RuntimeException('Metode pembayaran tidak tersedia untuk kasir offline.');
        }

        $isCash = $paymentMethod->type === 'cash' || strtoupper((string) ($paymentMethod->code ?? '')) === 'CASH';

        $notes = [];

        // Anggota dicek ulang di server. Bila sudah tidak aktif, transaksi tetap diterima sebagai pembeli umum.
        $member = filled($data['member_id'] ?? null)
            ? Member::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->find($data['member_id'])
            : null;

        if (filled($data['member_id'] ?? null) && ! $member) {
            $notes[] = 'Anggota yang dipilih di kasir offline tidak ditemukan atau tidak aktif saat transaksi dikirim; dicatat sebagai pembeli umum.';
        }

        $memberId = $member?->id;

        $products = Product::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('store_id', $store->id)
            ->whereIn('id', collect($data['items'])->pluck('product_id')->unique())
            ->with('units.tiers')
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($data['items'] as $item) {
            $product = $products->get((int) $item['product_id']);

            if (! $product) {
                throw new RuntimeException('Produk #'.$item['product_id'].' tidak ditemukan di toko koperasi ini.');
            }

            $unit = $product->units->firstWhere('id', $item['product_unit_id'] ?? null)
                ?? $product->units->firstWhere('is_default', true)
                ?? $product->units->first();

            $quantity = (int) $item['quantity'];
            $chargedPrice = round((float) $item['unit_price'], 2);
            $masterPrice = $unit ? $unit->effectivePrice($quantity, $memberId) : $product->effectiveSellingPriceForMember($memberId);
            // Barang timbangan: satu baris satu penimbangan, harganya sudah dikali berat.
            $grams = $product->is_weighed ? (int) ($item['weight_grams'] ?? 0) : 0;

            if ($grams > 0) {
                $quantity = 1;
                $masterPrice = ConsignmentPricing::weighedPrice($masterPrice, $grams);
            }

            if (abs($chargedPrice - $masterPrice) > 0.01) {
                $notes[] = "Harga «{$product->name}» saat dijual Rp".number_format($chargedPrice, 0, ',', '.').', harga master Rp'.number_format($masterPrice, 0, ',', '.').'.';
            }

            $lines[] = [
                'product' => $product,
                'unit' => $unit,
                'quantity' => $quantity,
                'price' => $chargedPrice,
                'factor' => $grams > 0 ? $grams : max(1, (int) ($unit?->conversion_factor ?? 1)),
                'label' => $grams > 0 ? ConsignmentQuantity::format($product, $grams) : ($unit?->label ?? $product->unit),
            ];
        }

        $subtotal = round(collect($lines)->sum(fn (array $line): float => $line['price'] * $line['quantity']), 2);
        [$discountAmount, $discountPercentage] = $this->discount($subtotal, $data);
        $total = max(0.0, $subtotal - $discountAmount);

        // Non-tunai dibayar pas sesuai total, sama seperti di kasir online.
        $cashReceived = $total > 0
            ? ($isCash ? round((float) $data['cash_received'], 2) : $total)
            : 0.0;

        if ($total > 0 && $cashReceived < $total) {
            throw new RuntimeException('Nominal bayar kurang dari total belanja.');
        }

        $change = max(0.0, round($cashReceived - $total, 2));

        if ($change > (float) config('pos.max_change_amount')) {
            throw new RuntimeException('Nominal bayar tidak wajar.');
        }

        $soldAt = Carbon::createFromTimestampMs((int) $data['created_at']);

        if ($soldAt->isFuture()) {
            $soldAt = now();
        }

        $shift = app(PosShiftService::class)->shiftAt($user, $soldAt);

        if (! $shift) {
            $notes[] = 'Tidak ada shift kasir yang terbuka pada saat transaksi offline ini terjadi; transaksi tidak masuk rekap tutup kasir.';
        } elseif (! $shift->isOpen()) {
            $notes[] = 'Transaksi offline ini terkirim setelah shift ditutup; uangnya tidak ikut dalam hitungan tutup kasir shift tersebut.';
        }

        return DB::transaction(function () use ($user, $data, $cooperativeId, $store, $member, $paymentMethod, $lines, $subtotal, $discountAmount, $discountPercentage, $total, $cashReceived, $change, $soldAt, $shift, $notes): PosTransaction {
            $transaction = PosTransaction::create([
                'payment_method_id' => $paymentMethod->id,
                'transaction_number' => PosTransaction::generateTransactionNumber($cooperativeId),
                'member_id' => $member?->id,
                'customer_name' => $member?->full_name,
                'subtotal' => $subtotal,
                'discount_percentage' => $discountPercentage,
                'discount_amount' => $discountAmount,
                'tax_amount' => 0,
                'total_amount' => $total,
                'cash_received' => $cashReceived,
                'change_amount' => $change,
                'status' => 'completed',
                'cashier_id' => $user->id,
                'pos_shift_id' => $shift?->id,
                'transaction_date' => $soldAt,
                'store_id' => $store->id,
                'cooperative_id' => $cooperativeId,
            ]);

            $fifo = app(ProductFifoStockService::class);
            $consignment = app(ConsignmentSaleService::class);
            $consignment->lockProducts(array_map(fn (array $line): int => (int) $line['product']->id, $lines));
            // Hak penitip mengikuti kesepakatan saat barang dijual. Barangnya sudah dibawa pembeli, jadi diskon yang
            // melewati hak penitip tidak ditolak: selisihnya ditanggung koperasi dan ditandai untuk diperiksa.
            $consignmentPlan = $consignment->plan(array_map(fn (array $line): array => [
                'product' => $line['product'],
                'product_unit_id' => $line['unit']?->id,
                'factor' => $line['factor'],
                'quantity' => $line['quantity'],
                'subtotal' => round($line['quantity'] * $line['price'], 2),
            ], $lines), round($discountAmount, 2), $soldAt);

            if ($consignmentPlan->rejection !== null) {
                $notes[] = $consignmentPlan->rejection.' Selisihnya ditanggung koperasi.';
            }

            foreach ($lines as $lineNumber => $line) {
                /** @var Product $product */
                $product = Product::query()->whereKey($line['product']->id)->lockForUpdate()->firstOrFail();
                $baseQty = $line['quantity'] * $line['factor'];
                $available = max(0, (int) $product->stock_quantity);
                $fromStock = min($baseQty, $available);
                $shortfall = $baseQty - $fromStock;
                $purchasePrice = (float) ($product->purchase_price ?? 0);

                $consignedLine = $consignmentPlan->lines[$lineNumber] ?? null;
                $taken = $fifo->consumeFifoLayers($product, $fromStock);
                $baseUnitCost = ((float) $taken['weighted_unit_cost'] * $fromStock + $purchasePrice * $shortfall) / $baseQty;
                $lineCost = $consignedLine['payable'] ?? $baseUnitCost * $baseQty;
                $unitCost = $lineCost / $line['quantity'];

                if ($shortfall > 0) {
                    $notes[] = $consignedLine !== null
                        ? "Stok titipan «{$product->name}» kurang ".ConsignmentQuantity::format($product, $shortfall).' saat transaksi dikirim; stok dikosongkan. Hitung sisanya di Titipan Anggota.'
                        : "Stok «{$product->name}» kurang {$shortfall} unit saat transaksi dikirim; stok dikosongkan dan perlu disesuaikan.";
                }

                $detail = PosTransactionDetail::create([
                    'pos_transaction_id' => $transaction->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'product_unit_id' => $line['unit']?->id,
                    'unit_label' => $line['label'],
                    'conversion_factor' => $line['factor'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['price'],
                    'cost_price' => $unitCost,
                    'discount_per_item' => 0,
                    'subtotal' => round($line['quantity'] * $line['price'], 2),
                    'profit' => round($line['price'] * $line['quantity'] - $lineCost, 2),
                ]);

                if ($consignedLine !== null) {
                    $consignment->record($detail, $product, $consignedLine, $taken['batches'], $soldAt, $shortfall);
                }

                // Observer detail mengurangi stok sebanyak yang terjual. Selisih di atas stok dikembalikan
                // agar stok tidak minus dan tetap cocok dengan lapisan FIFO (syarat checkout berikutnya).
                if ($shortfall > 0) {
                    Product::query()->whereKey($product->id)->increment('stock_quantity', $shortfall);
                    app(StockMovementService::class)->record(
                        $product,
                        StockMovement::TYPE_ADJUSTMENT,
                        $shortfall,
                        $transaction,
                        $transaction->transaction_number,
                        $user,
                        'Kasir offline: stok kurang saat sinkron, stok dikosongkan',
                    );
                }
            }

            // Kolom offline tidak ada di $fillable agar tidak bisa diisi dari mass assignment biasa.
            $transaction->forceFill([
                'offline_uuid' => $data['uuid'],
                'offline_number' => $data['number'] ?? null,
                'offline_created_at' => $soldAt,
                'review_note' => $notes === [] ? null : implode("\n", $notes),
            ])->save();

            return $transaction;
        }, ConcurrentUpdate::ATTEMPTS);
    }

    /**
     * Aturan diskon sama dengan kasir online: nominal mengalahkan persen.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: float, 1: float|null} [nominal, persen]
     */
    private function discount(float $subtotal, array $data): array
    {
        $amount = (float) ($data['discount_amount'] ?? 0);
        $percent = (float) ($data['discount_percentage'] ?? 0);

        if ($amount > 0) {
            $applied = min($amount, $subtotal);

            return [$applied, $subtotal > 0 ? round(($applied / $subtotal) * 100, 2) : null];
        }

        if ($percent > 0) {
            $percentage = min($percent, 100.0);

            return [min(round($subtotal * $percentage / 100, 0), $subtotal), $percentage];
        }

        return [0.0, null];
    }

    /**
     * Jurnal dibuat setelah transaksi tersimpan; kegagalannya dicatat agar pengelola tahu, bukan menggagalkan transaksi.
     */
    private function recordJournal(PosTransaction $transaction): void
    {
        try {
            $journal = AutoJournalService::createFromPosTransaction($transaction);
        } catch (\Throwable $e) {
            report($e);
            $journal = null;
        }

        if (! $journal) {
            $note = trim(($transaction->review_note ? $transaction->review_note."\n" : '').'Jurnal penjualan belum terbentuk.');
            $transaction->forceFill(['review_note' => $note])->save();
        }
    }
}
