<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Helpers\NumberGenerator;
use App\Models\ConsignmentCountItem;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentSettlement;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\Supplier;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Services\SavingBalanceUsageService;
use App\Support\ConcurrentUpdate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pembayaran hak penitip oleh bendahara, hanya untuk barang yang sudah dihitung dan selalu seluruhnya sekaligus.
 * Uangnya dari kas bendahara, rekening bank, atau masuk Simpanan Sukarela; tidak pernah dari laci kasir.
 */
class ConsignmentSettlementService
{
    public function __construct(
        private readonly ConsignmentAccess $access,
        private readonly ConsignmentJournalService $journals,
        private readonly SavingBalanceUsageService $savingUsage,
        private readonly MemberCreditService $credit,
        private readonly ConsignmentReturnService $returns,
    ) {}

    /**
     * Yang akan dibayar sekarang, beserta rinciannya untuk layar dan bukti.
     *
     * @return array{sold: float, compensation: float, deduction: float, amount: float, uncounted: float, store_debt: float, items: list<array<string, mixed>>, entry_ids: list<int>, last_count_id: int|null}
     */
    public function preview(Supplier $supplier): array
    {
        $entries = ConsignmentEntry::query()->payable()->where('supplier_id', $supplier->id)->orderBy('id')->get();
        $lastCountId = (int) (ConsignmentSettlement::query()->paid()->where('supplier_id', $supplier->id)->latest('id')->first()?->lines['last_count_id'] ?? 0);
        $counts = $this->countItemsAfter($supplier, $lastCountId);
        $productIds = $entries->pluck('product_id')->merge($counts->pluck('product_id'))->unique();
        $products = Product::withTrashed()->whereKey($productIds)->orderBy('name')->get();
        $entryIds = $entries->pluck('id')->flip();
        $items = [];

        foreach ($products as $product) {
            $own = $entries->where('product_id', $product->id);
            // Penjualan yang diretur sebelum dibayar cukup saling menghapus; yang sudah dibayar menjadi potongan.
            $isSold = fn (ConsignmentEntry $entry): bool => $entry->kind === ConsignmentEntry::KIND_SALE
                || ($entry->kind === ConsignmentEntry::KIND_REVERSAL && $entryIds->has($entry->reversal_of_id));
            $sold = $own->filter($isSold);
            $compensation = $own->where('kind', ConsignmentEntry::KIND_COMPENSATION);
            $deduction = $own->reject($isSold)->where('kind', '!=', ConsignmentEntry::KIND_COMPENSATION);
            $counted = $counts->where('product_id', $product->id);

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'unit' => $product->is_weighed ? 'kg' : $product->unit,
                'is_weighed' => (bool) $product->is_weighed,
                'sold_quantity' => (int) $sold->sum('quantity'),
                'sold_amount' => round((float) $sold->sum('amount'), 2),
                'compensation_quantity' => (int) $compensation->sum('quantity'),
                'compensation_amount' => round((float) $compensation->sum('amount'), 2),
                'deduction_quantity' => -(int) $deduction->sum('quantity'),
                'deduction_amount' => -round((float) $deduction->sum('amount'), 2),
                'expired_quantity' => (int) $counted->sum('expired_quantity'),
                'damaged_quantity' => (int) $counted->sum('damaged_quantity'),
                'returned_quantity' => (int) $counted->sum('returned_quantity'),
                'lost_quantity' => (int) $counted->sum('lost_quantity'),
                'store_damaged_quantity' => (int) $counted->sum('store_damaged_quantity'),
                'surplus_quantity' => (int) $counted->sum('surplus_quantity'),
            ];
        }

        $sum = fn (string $key): float => round(array_sum(array_column($items, $key)), 2);

        return [
            'sold' => $sum('sold_amount'),
            'compensation' => $sum('compensation_amount'),
            'deduction' => $sum('deduction_amount'),
            'amount' => round((float) $entries->sum('amount'), 2),
            'uncounted' => round((float) ConsignmentEntry::query()->uncounted()->unpaid()->where('supplier_id', $supplier->id)->sum('amount'), 2),
            // Hanya ditampilkan; tagihan kredit toko tidak dipotong otomatis.
            'store_debt' => $supplier->member_id ? $this->credit->outstandingTotal((int) $supplier->member_id) : 0.0,
            'items' => $items,
            'entry_ids' => array_map(intval(...), $entries->pluck('id')->all()),
            'last_count_id' => ($counts->max('consignment_count_id') ?? $lastCountId) ?: null,
        ];
    }

    /**
     * @param  float  $expectedAmount  Jumlah yang dilihat bendahara; ditolak bila sudah berubah.
     * @param  array{reference?: string|null, representative_name?: string|null, notes?: string|null}  $details
     *
     * @throws RuntimeException
     */
    public function pay(Supplier $supplier, string $method, float $expectedAmount, User $actor, array $details = [], ?string $idempotencyKey = null): ConsignmentSettlement
    {
        $cooperativeId = (int) $supplier->cooperative_id;
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_SETTLE);
        $this->access->assertEnabled($cooperativeId);

        if (! array_key_exists($method, ConsignmentSettlement::methodLabels())) {
            throw new RuntimeException('Pilih cara bayar.');
        }

        $settlement = DB::transaction(function () use ($supplier, $cooperativeId, $method, $expectedAmount, $actor, $details, $idempotencyKey): ConsignmentSettlement {
            // Dua bendahara yang membayar bersamaan antre di sini; yang kedua mendapati haknya sudah dibayar.
            $supplier = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = ConsignmentSettlement::query()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $due = $this->preview($supplier);

            if ($due['amount'] <= 0) {
                throw new RuntimeException(match (true) {
                    $due['amount'] < 0 => 'Potongan lebih besar dari hak penitip. Selisihnya dikurangkan dari pembayaran berikutnya.',
                    $due['uncounted'] > 0 => 'Hak penitip belum dapat dibayar karena sisa barang belum dihitung.',
                    default => 'Tidak ada hak penitip yang perlu dibayar.',
                });
            }

            if (abs($due['amount'] - $expectedAmount) >= 0.01) {
                throw new RuntimeException('Jumlah pembayaran berubah menjadi Rp'.number_format($due['amount'], 0, ',', '.').'. Mohon periksa kembali sebelum membayar.');
            }

            $settlement = ConsignmentSettlement::create([
                'cooperative_id' => $cooperativeId,
                'supplier_id' => $supplier->id,
                'settlement_number' => NumberGenerator::generateConsignmentSettlementNumber($cooperativeId),
                'sold_amount' => $due['sold'],
                'compensation_amount' => $due['compensation'],
                'deduction_amount' => $due['deduction'],
                'amount' => $due['amount'],
                'method' => $method,
                'reference' => $this->text($details['reference'] ?? null, 100),
                'representative_name' => $this->text($details['representative_name'] ?? null, 150),
                'notes' => $this->text($details['notes'] ?? null, 500),
                'status' => ConsignmentSettlement::STATUS_PAID,
                'lines' => ['items' => $due['items'], 'last_count_id' => $due['last_count_id']],
                'idempotency_key' => $idempotencyKey,
                'paid_at' => now(),
                'paid_by' => $actor->id,
            ]);

            $paid = ConsignmentEntry::query()->payable()->whereKey($due['entry_ids'])->update(['settlement_id' => $settlement->id]);

            if ($paid !== count($due['entry_ids'])) {
                throw new RuntimeException('Hak penitip berubah saat pembayaran diproses. Silakan coba kembali.');
            }

            if ($method === ConsignmentSettlement::METHOD_SAVING_DEPOSIT) {
                $settlement->update(['saving_transaction_id' => $this->deposit($this->depositor($supplier), $settlement, $actor)->id]);
            }

            $this->returns->markPickedUpOnPayment($supplier, $actor);

            return $settlement;
        }, ConcurrentUpdate::ATTEMPTS);

        if ($settlement->wasRecentlyCreated) {
            $this->journals->recordSettlement($settlement);
        }

        return $settlement;
    }

    /**
     * Batalkan pembayaran yang salah. Haknya kembali belum dibayar dan jurnalnya dibalik.
     *
     * @throws RuntimeException
     */
    public function cancel(ConsignmentSettlement $settlement, string $reason, User $actor): ConsignmentSettlement
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_CANCEL_SETTLEMENT);
        $reason = $this->text($reason, 500) ?? throw new RuntimeException('Tulis alasan pembatalannya.');

        $settlement = DB::transaction(function () use ($settlement, $reason, $actor): ConsignmentSettlement {
            Supplier::query()->whereKey($settlement->supplier_id)->lockForUpdate()->firstOrFail();
            $settlement = ConsignmentSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            if ($settlement->isCancelled()) {
                throw new RuntimeException('Pembayaran ini sudah dibatalkan.');
            }

            if ($settlement->method === ConsignmentSettlement::METHOD_SAVING_DEPOSIT) {
                $this->withdrawDeposit($settlement, $actor);
            }

            ConsignmentEntry::query()->where('settlement_id', $settlement->id)->update(['settlement_id' => null]);
            $settlement->update([
                'status' => ConsignmentSettlement::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
            ]);

            return $settlement;
        }, ConcurrentUpdate::ATTEMPTS);

        $this->journals->reverseSettlement($settlement);

        return $settlement;
    }

    /** @return Collection<int, ConsignmentCountItem> */
    private function countItemsAfter(Supplier $supplier, int $countId): Collection
    {
        return ConsignmentCountItem::query()
            ->whereHas('consignmentCount', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->where('consignment_count_id', '>', $countId)
            ->get();
    }

    /** Simpanan hanya dimiliki anggota, jadi supplier yang bukan anggota dibayar tunai atau transfer. */
    private function depositor(Supplier $supplier): Member
    {
        return $supplier->isMember()
            ? $supplier->member
            : throw new RuntimeException("{$supplier->name} bukan anggota aktif, sehingga tidak memiliki Simpanan Sukarela. Pilih tunai atau transfer.");
    }

    private function deposit(Member $member, ConsignmentSettlement $settlement, User $actor): SavingTransaction
    {
        $account = $this->voluntaryAccount($member);
        $amount = round((float) $settlement->amount, 2);
        $before = round((float) $account->balance, 2);

        $account->forceFill([
            'balance' => round($before + $amount, 2),
            'total_deposits' => round((float) $account->total_deposits + $amount, 2),
        ])->save();

        return $this->savingTransaction($account, 'sukarela', $amount, $before, $actor, "Hasil titipan barang {$settlement->settlement_number}");
    }

    private function withdrawDeposit(ConsignmentSettlement $settlement, User $actor): void
    {
        $account = SavingAccount::query()
            ->whereKey($settlement->savingTransaction?->saving_account_id)
            ->lockForUpdate()
            ->first() ?? throw new RuntimeException('Rekening simpanan penitip tidak ditemukan, jadi pembayaran ini tidak bisa dibatalkan.');
        $amount = round((float) $settlement->amount, 2);
        $usable = $this->savingUsage->usableAmountFor($account);

        if ($amount > $usable) {
            throw new RuntimeException('Uangnya sudah ditarik dari simpanan. Saldo yang bisa diambil kembali tinggal Rp'.number_format($usable, 0, ',', '.').', jadi pembayaran ini tidak bisa dibatalkan.');
        }

        $before = round((float) $account->balance, 2);
        $account->forceFill([
            'balance' => round($before - $amount, 2),
            'total_withdrawals' => round((float) $account->total_withdrawals + $amount, 2),
        ])->save();

        $this->savingTransaction($account, 'penarikan', $amount, $before, $actor, "Pembatalan hasil titipan barang {$settlement->settlement_number}");
    }

    private function savingTransaction(SavingAccount $account, string $type, float $amount, float $before, User $actor, string $description): SavingTransaction
    {
        // Kolom metode bayar wajib diisi, padahal ini pemindahan di dalam koperasi: pakai metode "lainnya" bila ada.
        $method = PaymentMethod::query()
            ->exceptInternalMethods()
            ->where('cooperative_id', $account->cooperative_id)
            ->where('is_active', true)
            ->orderByRaw("CASE type WHEN 'other' THEN 1 WHEN 'cash' THEN 2 ELSE 3 END")
            ->orderBy('id')
            ->first() ?? throw new RuntimeException('Koperasi belum punya metode pembayaran aktif.');

        return SavingTransaction::create([
            'cooperative_id' => $account->cooperative_id,
            'saving_account_id' => $account->id,
            'processed_by' => $actor->id,
            'transaction_type' => $type,
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => $account->balance,
            'payment_method_id' => $method->id,
            'confirmation_status' => 'confirmed',
            // Penandanya mencegah jurnal setoran kas; jurnalnya dibuat ConsignmentJournalService.
            'description' => $description.' '.ConsignmentJournalService::PAYOUT_MARKER,
            'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $account->cooperative_id),
            'transaction_date' => now()->toDateString(),
        ]);
    }

    private function voluntaryAccount(Member $member): SavingAccount
    {
        $type = SavingType::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'LIKE', '%sukarela%')->orWhere('name', 'LIKE', '%voluntary%'))
            ->first() ?? throw new RuntimeException('Jenis Simpanan Sukarela belum ada di koperasi ini. Pilih cara bayar lain.');

        $find = fn (): ?SavingAccount => SavingAccount::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->where('saving_type_id', $type->id)
            ->lockForUpdate()
            ->first();

        $account = $find();

        if (! $account) {
            $member->createSavingAccount($type);
            $account = $find();
        }

        return $account ?? throw new RuntimeException('Rekening Simpanan Sukarela penitip belum bisa dibuat. Pilih cara bayar lain.');
    }

    private function text(?string $value, int $length): ?string
    {
        return mb_substr(trim((string) $value), 0, $length) ?: null;
    }
}
