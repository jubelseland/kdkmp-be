<?php

namespace App\Services;

use App\Models\MemberReceivable;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Return penuh transaksi kasir. Stok dan jurnal pembalik diproses oleh PosTransactionObserver;
 * di sini dicatat siapa yang meretur dan laci shift mana yang mengeluarkan uangnya.
 */
class PosRefundService
{
    /**
     * Uang tunai dari shift yang sudah ditutup (atau tanpa shift) harus jelas keluar dari laci mana.
     * Selama shift asalnya masih terbuka, transaksi yang diretur cukup tidak dihitung di shift itu.
     */
    public function needsRefundSource(PosTransaction $transaction): bool
    {
        // Belanja kredit yang sudah dilunasi tunai: kelebihan bayar dikembalikan tunai dari laci yang dipilih.
        if ($transaction->paymentMethod?->isMemberCredit()) {
            return app(MemberCreditService::class)->hasCashPaidAllocations($transaction);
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
        return DB::transaction(function () use ($transaction, $actor, $reason, $refundShiftId): PosTransaction {
            // Dikunci agar dua permintaan bersamaan tidak mengembalikan stok dua kali.
            $locked = PosTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isCompleted()) {
                throw new RuntimeException('Hanya transaksi dengan status selesai yang bisa diproses return.');
            }

            // Tagihan yang sudah dihapus buku dibukukan sebagai kerugian; retur tidak boleh mengubahnya diam-diam.
            if (MemberReceivable::query()
                ->where('pos_transaction_id', $locked->id)
                ->where('status', MemberReceivable::STATUS_WRITTEN_OFF)
                ->exists()) {
                throw new RuntimeException('Tagihan belanja kredit ini sudah dihapus buku, jadi transaksinya tidak dapat diretur.');
            }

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
        });
    }
}
