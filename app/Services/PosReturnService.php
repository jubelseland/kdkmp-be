<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MemberReceivable;
use App\Models\PosTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Proses return transaksi POS secara terkunci dan idempotent.
 *
 * Stok/FIFO dan jurnal pembalik ditangani observer saat status berubah menjadi refunded;
 * service ini hanya memvalidasi status, mencatat alasan, waktu retur, dan shift tempat retur diproses.
 */
class PosReturnService
{
    public function __construct(
        private readonly PosShiftService $posShiftService,
    ) {}

    /**
     * @throws RuntimeException Pesan aman ditampilkan ke kasir/pengelola.
     */
    public function refund(PosTransaction $transaction, User $actor, string $reason): PosTransaction
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new RuntimeException('Alasan return wajib diisi.');
        }

        return DB::transaction(function () use ($transaction, $actor, $reason): PosTransaction {
            $locked = PosTransaction::withTrashed()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw new RuntimeException('Transaksi POS tidak ditemukan.');
            }

            if ($locked->trashed()) {
                throw new RuntimeException('Transaksi POS yang sudah dihapus tidak dapat diretur.');
            }

            // Idempotent: klik/request ganda tidak mengembalikan stok atau membalik jurnal dua kali.
            if ($locked->status === 'refunded') {
                return $locked;
            }

            if ($locked->status !== 'completed') {
                throw new RuntimeException('Hanya transaksi berstatus selesai yang dapat diretur.');
            }

            if (MemberReceivable::query()
                ->where('pos_transaction_id', $locked->id)
                ->where('status', MemberReceivable::STATUS_WRITTEN_OFF)
                ->exists()) {
                throw new RuntimeException('Tagihan belanja kredit ini sudah dihapus buku, jadi transaksinya tidak dapat diretur.');
            }

            $shift = $this->posShiftService->currentShift($actor);
            $now = now();
            $refundNote = sprintf(
                '[RETURN %s oleh %s] %s',
                $now->format('d/m/Y H:i:s'),
                $actor->name ?? 'System',
                $reason,
            );

            $currentNotes = trim((string) ($locked->notes ?? ''));
            $newNotes = $currentNotes !== '' ? $currentNotes.PHP_EOL.$refundNote : $refundNote;

            $locked->forceFill([
                'status' => 'refunded',
                'notes' => $newNotes,
                'refunded_at' => $now,
                'refund_shift_id' => $shift?->id,
            ])->save();

            return $locked->refresh();
        });
    }
}
