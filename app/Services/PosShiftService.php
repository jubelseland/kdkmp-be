<?php

namespace App\Services;

use App\Models\MemberReceivablePayment;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Buka dan tutup shift kasir. Uang seharusnya di laci = modal awal + penjualan tunai berstatus selesai
 * selama shift + pelunasan piutang anggota secara tunai - kelebihan bayar yang dikembalikan tunai;
 * transaksi yang diretur di shift yang sama tidak dihitung karena uangnya sudah dikembalikan.
 * Belanja kredit anggota tidak menambah uang di laci.
 */
class PosShiftService
{
    /** Shift yang sedang terbuka milik kasir ini, bila ada. */
    public function currentShift(User $user): ?PosShift
    {
        if (! $user->cooperative_id) {
            return null;
        }

        return PosShift::query()
            ->open()
            ->where('cooperative_id', $user->cooperative_id)
            ->where('cashier_id', $user->id)
            ->latest('opened_at')
            ->first();
    }

    /**
     * Shift kasir yang sedang berjalan pada waktu tertentu. Dipakai transaksi offline yang baru
     * terkirim belakangan, agar masuk ke shift saat penjualan terjadi, bukan saat sinkron.
     */
    public function shiftAt(User $user, CarbonInterface $at): ?PosShift
    {
        if (! $user->cooperative_id) {
            return null;
        }

        // Waktu dari perangkat offline bisa ber-zona UTC; kolom disimpan dalam zona waktu aplikasi.
        $at = CarbonImmutable::instance($at)->setTimezone(config('app.timezone'));

        return PosShift::query()
            ->where('cooperative_id', $user->cooperative_id)
            ->where('cashier_id', $user->id)
            ->where('opened_at', '<=', $at)
            ->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>=', $at))
            ->latest('opened_at')
            ->first();
    }

    /**
     * @throws RuntimeException Pesan ditulis untuk kasir.
     */
    public function open(User $user, float $openingCash, ?string $note = null): PosShift
    {
        if (! $user->cooperative_id) {
            throw new RuntimeException('Akun Anda belum terhubung dengan koperasi.');
        }

        if ($openingCash < 0) {
            throw new RuntimeException('Modal awal tidak boleh minus.');
        }

        if ($this->currentShift($user)) {
            throw new RuntimeException('Anda masih punya shift yang terbuka. Tutup shift tersebut terlebih dahulu.');
        }

        $store = Store::official()->where('cooperative_id', $user->cooperative_id)->first();

        if (! $store) {
            throw new RuntimeException('Toko official koperasi belum diset.');
        }

        try {
            return PosShift::create([
                'cooperative_id' => $user->cooperative_id,
                'store_id' => $store->id,
                'cashier_id' => $user->id,
                'status' => PosShift::STATUS_OPEN,
                'open_lock' => true,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
                'opening_note' => filled($note) ? trim($note) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan buka shift bersamaan (mis. klik ganda); index unik menolak yang kedua.
            throw new RuntimeException('Anda masih punya shift yang terbuka. Tutup shift tersebut terlebih dahulu.');
        }
    }

    /**
     * Rekap transaksi selama shift.
     *
     * @return array{
     *     transaction_count: int,
     *     refunded_count: int,
     *     cancelled_count: int,
     *     gross_sales: float,
     *     discount_total: float,
     *     cash_sales: float,
     *     non_cash_sales: float,
     *     credit_sales: float,
     *     receivable_cash_payments: float,
     *     receivable_cash_refunds: float,
     *     opening_cash: float,
     *     expected_cash: float,
     *     payment_methods: list<array{payment_method_id: int|null, name: string, is_cash: bool, count: int, total: float}>
     * }
     */
    public function summarize(PosShift $shift): array
    {
        $transactions = PosTransaction::query()
            ->where('pos_shift_id', $shift->id)
            ->with('paymentMethod')
            ->get(['id', 'status', 'total_amount', 'discount_amount', 'payment_method_id']);

        // Retur transaksi dari shift lain diproses di shift ini: uang tunai keluar dari laci shift ini.
        $crossShiftRefunds = PosTransaction::query()
            ->where('refund_shift_id', $shift->id)
            ->where(function ($query) use ($shift): void {
                $query->whereNull('pos_shift_id')
                    ->orWhere('pos_shift_id', '!=', $shift->id);
            })
            ->where('status', 'refunded')
            ->with('paymentMethod')
            ->get(['id', 'pos_shift_id', 'status', 'total_amount', 'payment_method_id']);

        $completed = $transactions->where('status', 'completed');

        $paymentMethods = $completed
            ->groupBy('payment_method_id')
            ->map(function ($group, $paymentMethodId): array {
                $method = $group->first()->paymentMethod;

                return [
                    'payment_method_id' => $paymentMethodId !== '' ? (int) $paymentMethodId : null,
                    'name' => (string) ($method?->name ?? 'Tidak diketahui'),
                    'is_cash' => (bool) $method?->isCash(),
                    'count' => $group->count(),
                    'total' => round((float) $group->sum('total_amount'), 2),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();

        $grossSales = round((float) $completed->sum('total_amount'), 2);
        $completedCashSales = round((float) collect($paymentMethods)->where('is_cash', true)->sum('total'), 2);
        $completedCreditSales = round((float) $completed
            ->filter(fn (PosTransaction $transaction): bool => (bool) $transaction->paymentMethod?->isMemberCredit())
            ->sum('total_amount'), 2);

        $crossShiftCashRefunds = round((float) $crossShiftRefunds
            ->filter(fn (PosTransaction $transaction): bool => (bool) $transaction->paymentMethod?->isCash())
            ->sum('total_amount'), 2);
        $crossShiftCreditRefunds = round((float) $crossShiftRefunds
            ->filter(fn (PosTransaction $transaction): bool => (bool) $transaction->paymentMethod?->isMemberCredit())
            ->sum('total_amount'), 2);
        $crossShiftNonCashRefunds = round((float) $crossShiftRefunds
            ->reject(fn (PosTransaction $transaction): bool => $transaction->paymentMethod?->isCash() || $transaction->paymentMethod?->isMemberCredit())
            ->sum('total_amount'), 2);

        // Belanja kredit tidak menambah uang di laci; pelunasan tunai menambah, pengembalian kelebihan bayar mengurangi.
        $receivableCash = MemberReceivablePayment::query()
            ->where('pos_shift_id', $shift->id)
            ->where('method', MemberReceivablePayment::METHOD_CASH)
            ->confirmed()
            ->get(['direction', 'amount']);
        $receivableCashPayments = round((float) $receivableCash->where('direction', MemberReceivablePayment::DIRECTION_PAYMENT)->sum('amount'), 2);
        $receivableCashRefunds = round((float) $receivableCash->where('direction', MemberReceivablePayment::DIRECTION_REFUND)->sum('amount'), 2);

        $cashSales = round($completedCashSales - $crossShiftCashRefunds, 2);
        $creditSales = round($completedCreditSales - $crossShiftCreditRefunds, 2);
        $nonCashSales = round(($grossSales - $completedCashSales - $completedCreditSales) - $crossShiftNonCashRefunds, 2);
        $openingCash = round((float) $shift->opening_cash, 2);

        return [
            'transaction_count' => $completed->count(),
            'refunded_count' => $transactions->where('status', 'refunded')->count() + $crossShiftRefunds->count(),
            'cancelled_count' => $transactions->where('status', 'cancelled')->count(),
            'gross_sales' => $grossSales,
            'discount_total' => round((float) $completed->sum('discount_amount'), 2),
            'cash_sales' => $cashSales,
            'non_cash_sales' => $nonCashSales,
            'credit_sales' => $creditSales,
            'receivable_cash_payments' => $receivableCashPayments,
            'receivable_cash_refunds' => $receivableCashRefunds,
            'opening_cash' => $openingCash,
            'expected_cash' => round($openingCash + $cashSales + $receivableCashPayments - $receivableCashRefunds, 2),
            'payment_methods' => $paymentMethods,
        ];
    }

    /**
     * Tutup shift: simpan rekap, uang seharusnya, uang dihitung, dan selisihnya.
     *
     * @throws RuntimeException Pesan ditulis untuk kasir.
     */
    public function close(PosShift $shift, User $closedBy, float $countedCash, ?string $note = null): PosShift
    {
        if ($countedCash < 0) {
            throw new RuntimeException('Uang yang dihitung tidak boleh minus.');
        }

        return DB::transaction(function () use ($shift, $closedBy, $countedCash, $note): PosShift {
            $locked = PosShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw new RuntimeException('Shift ini sudah ditutup.');
            }

            $summary = $this->summarize($locked);
            $countedCash = round($countedCash, 2);
            $difference = round($countedCash - $summary['expected_cash'], 2);

            if ($difference !== 0.0 && blank($note)) {
                throw new RuntimeException('Ada selisih kas. Isi catatan penyebab selisih sebelum menutup shift.');
            }

            $locked->update([
                'status' => PosShift::STATUS_CLOSED,
                'open_lock' => null,
                'closed_at' => now(),
                'closed_by' => $closedBy->id,
                'expected_cash' => $summary['expected_cash'],
                'counted_cash' => $countedCash,
                'cash_difference' => $difference,
                'closing_summary' => $summary,
                'closing_note' => filled($note) ? trim($note) : null,
            ]);

            return $locked;
        });
    }
}
