<?php

namespace App\Services;

use App\Helpers\NumberGenerator;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\User;
use App\Services\Consignment\ConsignmentSaleService;
use App\Support\ConcurrentUpdate;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Return transaksi kasir, penuh atau per barang. Stok dan jurnal pembalik diproses oleh PosTransactionObserver;
 * di sini dicatat siapa yang meretur dan laci shift mana yang mengeluarkan uangnya.
 */
class PosRefundService
{
    public function __construct(
        private readonly ConsignmentSaleService $consignment,
        private readonly ProductFifoStockService $fifo,
        private readonly SavingBalancePaymentService $savingPayments,
    ) {}

    /**
     * Uang tunai dari shift yang sudah ditutup (atau tanpa shift) harus jelas keluar dari laci mana.
     * Selama shift asalnya masih terbuka, transaksi yang diretur cukup tidak dihitung di shift itu.
     */
    public function needsRefundSource(PosTransaction $transaction): bool
    {
        // Belanja kredit yang sudah dilunasi tunai atau transfer: kelebihan bayar dikembalikan tunai dari laci yang dipilih.
        if ($transaction->paymentMethod?->isMemberCredit()) {
            return app(MemberCreditService::class)->mayNeedCashRefund($transaction);
        }

        return (bool) $transaction->paymentMethod?->isCash()
            && (float) $transaction->total_amount > 0
            && ! $transaction->shift?->isOpen();
    }

    /**
     * @param  int|null  $refundShiftId  Shift terbuka yang lacinya mengembalikan uang; null = di luar laci kasir.
     *
     * @throws RuntimeException Pesan ditulis untuk pengguna.
     */
    public function refund(PosTransaction $transaction, User $actor, string $reason, ?int $refundShiftId = null): PosTransaction
    {
        return $this->process($transaction, $actor, $reason, $refundShiftId);
    }

    /**
     * Retur sebagian barang. Struk asal diretur utuh lewat jalur yang sama, lalu barang yang tidak dikembalikan pindah
     * ke struk pengganti dengan harga, tanggal, kasir, dan cara bayar yang sama. Uang yang keluar adalah selisihnya.
     *
     * @param  array<int, int>  $quantities  Jumlah yang dikembalikan menurut nomor baris transaksi.
     * @return PosTransaction|null Struk pengganti, atau null bila semua barang dikembalikan.
     *
     * @throws RuntimeException Pesan ditulis untuk pengguna.
     */
    public function refundItems(PosTransaction $transaction, User $actor, string $reason, array $quantities, ?int $refundShiftId = null): ?PosTransaction
    {
        $replacement = NumberGenerator::withPosTransactionLock((int) $transaction->cooperative_id, fn (): ?PosTransaction => DB::transaction(
            function () use ($transaction, $actor, $reason, $quantities, $refundShiftId): ?PosTransaction {
                $original = PosTransaction::query()
                    ->with(['details', 'paymentMethod', 'member', 'shift'])
                    ->whereKey($transaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $original->isCompleted()) {
                    throw new RuntimeException('Hanya transaksi dengan status selesai yang bisa diproses return.');
                }

                $returned = $this->validQuantities($original, $quantities);
                $kept = $original->details
                    ->mapWithKeys(fn (PosTransactionDetail $detail): array => [$detail->id => $detail->quantity - ($returned[$detail->id] ?? 0)])
                    ->filter(fn (int $quantity): bool => $quantity > 0)
                    ->all();

                if ($kept === []) {
                    $this->process($original, $actor, $reason, $refundShiftId);

                    return null;
                }

                return $this->replace($original, $actor, $reason, $returned, $kept, $refundShiftId);
            },
            ConcurrentUpdate::ATTEMPTS,
        ));

        // Seperti di kasir, jurnal dibuat setelah penjualannya tersimpan; kegagalannya masuk daftar jurnal gagal.
        if ($replacement) {
            AutoJournalService::createFromPosTransaction($replacement->fresh(['details.product', 'paymentMethod', 'store']));
        }

        return $replacement;
    }

    /**
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function validQuantities(PosTransaction $original, array $quantities): array
    {
        $returned = array_filter(array_map(intval(...), $quantities), fn (int $quantity): bool => $quantity !== 0);
        $details = $original->details->keyBy('id');

        if ($returned === []) {
            throw new RuntimeException('Pilih barang yang dikembalikan dan jumlahnya.');
        }

        foreach ($returned as $detailId => $quantity) {
            $detail = $details->get($detailId) ?? throw new RuntimeException('Barang yang dipilih tidak ada di transaksi ini.');

            if ($quantity < 0 || $quantity > $detail->quantity) {
                throw new RuntimeException("Jumlah {$detail->product_name} yang dikembalikan paling banyak {$detail->quantity}.");
            }
        }

        return $returned;
    }

    /**
     * @param  array<int, int>  $returned
     * @param  array<int, int>  $kept
     */
    private function replace(PosTransaction $original, User $actor, string $reason, array $returned, array $kept, ?int $refundShiftId): PosTransaction
    {
        $locked = $this->consignment->lockedAmounts($original);
        $lines = $this->keptConsignedLines($original, $locked, $kept);
        $total = $this->keptTotal($original, $locked, $lines, $kept);
        $subtotal = round((float) $original->details->sum(fn (PosTransactionDetail $detail): float => $this->netPrice($detail) * ($kept[$detail->id] ?? 0)), 2);
        $savingAccountId = $this->savingPayments->paymentFor($original)?->saving_account_id;
        $isCredit = (bool) $original->paymentMethod?->isMemberCredit();

        $replacement = new PosTransaction([
            ...$original->only(['store_id', 'cooperative_id', 'cashier_id', 'member_id', 'customer_name', 'payment_method_id', 'transaction_date']),
            'transaction_number' => NumberGenerator::generatePosReplacementNumber($original),
            'subtotal' => $subtotal,
            'discount_amount' => max(0, round($subtotal - $total, 2)),
            'tax_amount' => 0,
            'total_amount' => $total,
            'cash_received' => $isCredit ? 0 : $total,
            'change_amount' => 0,
            'status' => 'completed',
            'notes' => "Pengganti {$original->transaction_number}: sebagian barang dikembalikan.",
        ]);
        $replacement->replaces_transaction_id = $original->id;
        $replacement->save();

        if ($isCredit) {
            app(MemberCreditService::class)->recordReplacementSale($replacement, $original);
        }

        $refunded = $this->process($original, $actor, $reason." (sebagian; struk pengganti {$replacement->transaction_number})", $refundShiftId, array_keys($returned));

        // Uang struk pengganti berada di laci yang sama dengan uang struk asal, supaya hitungan lacinya berkurang
        // tepat sebesar barang yang dikembalikan.
        $replacement->update(['pos_shift_id' => $original->shift?->isOpen() ? $original->pos_shift_id : $refunded->refund_shift_id]);

        foreach ($original->details as $detail) {
            if (isset($kept[$detail->id])) {
                $this->keepLine($replacement, $original, $detail, $kept[$detail->id], $lines[$detail->id] ?? null, $locked[$detail->id] ?? null);
            }
        }

        if ($savingAccountId !== null && $total > 0) {
            $this->savingPayments->pay(
                $original->member,
                $replacement,
                $original->paymentMethod,
                (int) $savingAccountId,
                $total,
                "Pembayaran transaksi POS {$replacement->transaction_number}",
            );
        }

        return $replacement;
    }

    /**
     * Uang pembeli dan hak penitip untuk barang titipan yang tidak dikembalikan, sebanding dengan jumlahnya.
     *
     * @param  array<int, array{payable: float, gross: float}>  $locked
     * @param  array<int, int>  $kept
     * @return array<int, array{payable: float, gross: float}>
     */
    private function keptConsignedLines(PosTransaction $original, array $locked, array $kept): array
    {
        $lines = [];

        foreach ($original->details as $detail) {
            if (! isset($locked[$detail->id], $kept[$detail->id])) {
                continue;
            }

            $share = $kept[$detail->id] / $detail->quantity;
            $payable = round($locked[$detail->id]['payable'] * $share);
            $gross = round($locked[$detail->id]['gross'] * $share);
            // Pembulatan tidak boleh membuat koperasi menanggung kekurangan yang tidak ada di struk asal.
            $lines[$detail->id] = [
                'payable' => $payable,
                'gross' => $locked[$detail->id]['gross'] >= $locked[$detail->id]['payable'] ? max($gross, $payable) : $gross,
            ];
        }

        return $lines;
    }

    /**
     * @param  array<int, array{gross: float}>  $locked
     * @param  array<int, array{gross: float}>  $lines
     * @param  array<int, int>  $kept
     */
    private function keptTotal(PosTransaction $original, array $locked, array $lines, array $kept): float
    {
        $own = $original->details->reject(fn (PosTransactionDetail $detail): bool => isset($locked[$detail->id]));
        $ownSubtotal = (float) $own->sum('subtotal');
        $ownPaid = (float) $original->total_amount - array_sum(array_column($locked, 'gross'));
        $ownKept = (float) $own->sum(fn (PosTransactionDetail $detail): float => $this->netPrice($detail) * ($kept[$detail->id] ?? 0));

        return round(array_sum(array_column($lines, 'gross')) + ($ownSubtotal > 0 ? $ownPaid * $ownKept / $ownSubtotal : 0));
    }

    /**
     * @param  array{payable: float, gross: float}|null  $line  Null untuk barang milik koperasi.
     * @param  array<string, mixed>|null  $locked
     */
    private function keepLine(PosTransaction $replacement, PosTransaction $original, PosTransactionDetail $detail, int $quantity, ?array $line, ?array $locked): void
    {
        $product = Product::withTrashed()->whereKey($detail->product_id)->lockForUpdate()->firstOrFail();
        $subtotal = round($this->netPrice($detail) * $quantity, 2);
        $baseQuantity = $quantity * max(1, (int) $detail->conversion_factor);
        $cost = $line['payable'] ?? (float) $this->fifo->consumeFifoLayers($product, $baseQuantity)['total_cost'];

        $copy = PosTransactionDetail::create([
            ...$detail->only(['product_id', 'product_name', 'sku', 'product_unit_id', 'unit_label', 'conversion_factor', 'unit_price', 'discount_per_item']),
            'pos_transaction_id' => $replacement->id,
            'quantity' => $quantity,
            'cost_price' => $cost / $quantity,
            'subtotal' => $subtotal,
            'profit' => round($subtotal - $cost, 2),
        ]);

        if ($line !== null) {
            $copy->setRelation('posTransaction', $replacement);
            $this->consignment->carryOver($copy, $product->refresh(), $line, $locked, $original->offline_created_at ?? $original->created_at);
        }
    }

    private function netPrice(PosTransactionDetail $detail): float
    {
        return max(0.0, (float) $detail->unit_price - (float) $detail->discount_per_item);
    }

    /** @param  list<int>|null  $returnedDetailIds  Baris yang benar-benar dikembalikan; null = semuanya. */
    private function process(PosTransaction $transaction, User $actor, string $reason, ?int $refundShiftId, ?array $returnedDetailIds = null): PosTransaction
    {
        return DB::transaction(function () use ($transaction, $actor, $reason, $refundShiftId, $returnedDetailIds): PosTransaction {
            // Dikunci agar dua permintaan bersamaan tidak mengembalikan stok dua kali.
            $locked = PosTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isCompleted()) {
                throw new RuntimeException('Hanya transaksi dengan status selesai yang bisa diproses return.');
            }

            $this->assertGoodsCanComeBack($locked, $returnedDetailIds);

            // Tagihan yang sudah dihapus buku dibukukan sebagai kerugian; retur tidak boleh mengubahnya diam-diam.
            app(MemberCreditService::class)->assertSaleNotWrittenOff($locked);

            $shiftId = null;

            if ($refundShiftId !== null && $this->needsRefundSource($locked)) {
                $shift = PosShift::query()
                    ->open()
                    ->where('cooperative_id', $locked->cooperative_id)
                    ->lockForUpdate()
                    ->find($refundShiftId);

                if (! $shift) {
                    throw new RuntimeException('Shift sumber uang sudah ditutup. Pilih shift lain.');
                }

                $shiftId = $shift->id;
            }

            $note = '[RETURN '.now()->format('d/m/Y H:i:s').' oleh '.$actor->name.'] '.trim($reason);

            $locked->forceFill([
                'status' => 'refunded',
                'notes' => filled($locked->notes) ? trim($locked->notes).PHP_EOL.$note : $note,
                'refunded_at' => now(),
                'refunded_by' => $actor->id,
                'refund_shift_id' => $shiftId,
            ])->save();

            return $locked;
        }, ConcurrentUpdate::ATTEMPTS);
    }

    /**
     * Titipan yang sudah lewat tanggal kedaluwarsa dan dibeli lebih dari sehari lalu tidak diterima kembali.
     *
     * @param  list<int>|null  $detailIds
     */
    private function assertGoodsCanComeBack(PosTransaction $transaction, ?array $detailIds): void
    {
        $lines = $this->consignment->unreturnableLines($transaction);
        $names = array_unique($detailIds === null ? $lines : array_intersect_key($lines, array_flip($detailIds)));

        if ($names !== []) {
            throw new RuntimeException(implode(', ', $names).' sudah lewat tanggal kedaluwarsa dan dibeli lebih dari sehari lalu, jadi tidak bisa dikembalikan. Pilih barang lain saja.');
        }
    }
}
