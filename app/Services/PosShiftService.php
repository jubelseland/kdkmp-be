<?php

namespace App\Services;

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
 * selama shift - uang retur transaksi shift lain yang dikeluarkan dari laci ini. Transaksi yang diretur
 * di shift asalnya cukup tidak dihitung karena uangnya sudah dikembalikan.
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
     *     cash_refunds: float,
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

        $cashSales = round((float) collect($paymentMethods)->where('is_cash', true)->sum('total'), 2);
        $grossSales = round((float) $completed->sum('total_amount'), 2);
        $openingCash = round((float) $shift->opening_cash, 2);
        $cashRefunds = round((float) PosTransaction::query()
            ->where('refund_shift_id', $shift->id)
            ->where('status', 'refunded')
            ->sum('total_amount'), 2);

        return [
            'transaction_count' => $completed->count(),
            'refunded_count' => $transactions->where('status', 'refunded')->count(),
            'cancelled_count' => $transactions->where('status', 'cancelled')->count(),
            'gross_sales' => $grossSales,
            'discount_total' => round((float) $completed->sum('discount_amount'), 2),
            'cash_sales' => $cashSales,
            'non_cash_sales' => round($grossSales - $cashSales, 2),
            'cash_refunds' => $cashRefunds,
            'opening_cash' => $openingCash,
            'expected_cash' => round($openingCash + $cashSales - $cashRefunds, 2),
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
