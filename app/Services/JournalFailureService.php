<?php

namespace App\Services;

use App\Models\ConsignmentCount;
use App\Models\ConsignmentSettlement;
use App\Models\JournalEntry;
use App\Models\JournalFailure;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Services\Consignment\ConsignmentJournalService;
use App\Support\ConcurrentUpdate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Throwable;

/**
 * Jurnal otomatis yang gagal dibuat tidak boleh hilang diam-diam.
 *
 * - track(): dipanggil setiap kali jurnal dicoba dibuat. Gagal dicatat ke daftar jurnal gagal; berhasil menandai selesai.
 * - retry(): mencoba ulang satu baris. Sumber yang sudah tidak perlu jurnal (dihapus, dibatalkan) ditandai selesai.
 * - sweep(): dijadwalkan berkala. Mencoba ulang semua yang gagal dan menemukan transaksi yang jurnalnya
 *   belum ada sama sekali (mis. proses terhenti sebelum sempat dicatat).
 */
class JournalFailureService
{
    /** Setelah sekian kali gagal, percobaan otomatis berhenti dan admin perlu memperbaiki akun lalu mencoba manual. */
    public const MAX_AUTOMATIC_ATTEMPTS = 10;

    /** Transaksi lebih lama dari ini tidak diperiksa ulang oleh sweep. */
    public const SWEEP_DAYS = 30;

    /**
     * Catat hasil percobaan membuat jurnal. Tidak pernah melempar error: pencatatan tidak boleh
     * menggagalkan transaksi penjualannya.
     */
    public static function track(Model $source, string $kind, ?JournalEntry $journal, ?string $reason = null): void
    {
        try {
            if ($journal !== null) {
                JournalFailure::query()
                    ->where('source_type', $source->getMorphClass())
                    ->where('source_id', $source->getKey())
                    ->where('kind', $kind)
                    ->whereNull('resolved_at')
                    ->update(['resolved_at' => now(), 'resolution_note' => 'Jurnal berhasil dibuat']);

                return;
            }

            $failure = JournalFailure::query()->firstOrNew([
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'kind' => $kind,
            ]);

            $failure->fill([
                'cooperative_id' => $source->cooperative_id ?? null,
                'source_label' => self::labelFor($source),
                'reason' => $reason ?: 'Jurnal gagal dibuat. Periksa log aplikasi untuk detailnya.',
                'attempts' => $failure->exists && ! $failure->isResolved() ? $failure->attempts + 1 : 1,
                'last_attempted_at' => now(),
                'resolved_at' => null,
                'resolution_note' => null,
            ])->save();
        } catch (Throwable $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            report($e);
        }
    }

    /**
     * Coba ulang satu jurnal gagal.
     *
     * @return bool true bila jurnalnya sudah ada setelah percobaan (atau memang tidak diperlukan lagi)
     */
    public function retry(JournalFailure $failure): bool
    {
        if ($failure->isResolved()) {
            return true;
        }

        $source = $this->resolveSource($failure);

        if (! $source || ! $this->stillNeedsJournal($failure->kind, $source)) {
            $failure->forceFill([
                'resolved_at' => now(),
                'resolution_note' => 'Jurnal tidak diperlukan lagi (transaksi dihapus, dibatalkan, atau status berubah)',
            ])->save();

            return true;
        }

        try {
            match ($failure->kind) {
                JournalFailure::KIND_POS_SALE => AutoJournalService::createFromPosTransaction($source),
                JournalFailure::KIND_ORDER_SALE => AutoJournalService::createFromOrder($source),
                JournalFailure::KIND_CREDIT_PAYMENT => $source->isRefund()
                    ? app(MemberCreditJournalService::class)->recordRefund($source)
                    : app(MemberCreditJournalService::class)->recordPayment($source),
                JournalFailure::KIND_CREDIT_PAYMENT_REVERSAL => app(MemberCreditJournalService::class)->reversePayment($source),
                JournalFailure::KIND_CREDIT_WRITE_OFF => app(MemberCreditJournalService::class)->recordWriteOff($source),
                JournalFailure::KIND_CONSIGNMENT_COUNT => app(ConsignmentJournalService::class)->recordCount($source),
                JournalFailure::KIND_CONSIGNMENT_SETTLEMENT => app(ConsignmentJournalService::class)->recordSettlement($source),
                JournalFailure::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL => app(ConsignmentJournalService::class)->reverseSettlement($source),
            };
        } catch (Throwable $e) {
            report($e);
            self::track($source, $failure->kind, null, $e->getMessage());
        }

        return $failure->refresh()->isResolved();
    }

    /**
     * @return array{retried: int, resolved: int, found: int}
     */
    public function sweep(): array
    {
        $found = $this->recordMissingJournals();

        $retried = 0;
        $resolved = 0;

        JournalFailure::query()
            ->unresolved()
            ->where('attempts', '<', self::MAX_AUTOMATIC_ATTEMPTS)
            ->orderBy('id')
            ->each(function (JournalFailure $failure) use (&$retried, &$resolved): void {
                $retried++;

                if ($this->retry($failure)) {
                    $resolved++;
                }
            });

        return ['retried' => $retried, 'resolved' => $resolved, 'found' => $found];
    }

    /**
     * Transaksi yang seharusnya punya jurnal tetapi belum punya dan belum tercatat gagal.
     * Percobaan membuatnya langsung mencatat hasilnya lewat track().
     */
    private function recordMissingJournals(): int
    {
        $since = now()->subDays(self::SWEEP_DAYS);
        $found = 0;

        $hasJournal = fn (string $class) => JournalEntry::withTrashed()
            ->where('reference_type', $class)
            ->whereNotNull('reference_id')
            ->select('reference_id');

        PosTransaction::query()
            ->where('status', 'completed')
            ->where('created_at', '>=', $since)
            ->whereNotIn('id', $hasJournal(PosTransaction::class))
            ->whereNotIn('id', $this->trackedIds(PosTransaction::class, JournalFailure::KIND_POS_SALE))
            // Beri waktu pembuatan jurnal yang sedang berjalan (jurnal dibuat setelah detail transaksi tersimpan).
            ->where('created_at', '<=', now()->subMinutes(5))
            ->each(function (PosTransaction $transaction) use (&$found): void {
                $found++;
                AutoJournalService::createFromPosTransaction($transaction);
            });

        Order::query()
            ->where('status', 'completed')
            ->where('updated_at', '>=', $since)
            ->whereNotIn('id', $hasJournal(Order::class))
            ->whereNotIn('id', $this->trackedIds(Order::class, JournalFailure::KIND_ORDER_SALE))
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->each(function (Order $order) use (&$found): void {
                $found++;
                AutoJournalService::createFromOrder($order);
            });

        return $found;
    }

    private function trackedIds(string $class, string $kind)
    {
        return JournalFailure::query()
            ->where('source_type', (new $class)->getMorphClass())
            ->where('kind', $kind)
            ->whereNull('resolved_at')
            ->select('source_id');
    }

    private function resolveSource(JournalFailure $failure): ?Model
    {
        $class = match ($failure->kind) {
            JournalFailure::KIND_POS_SALE => PosTransaction::class,
            JournalFailure::KIND_ORDER_SALE => Order::class,
            JournalFailure::KIND_CREDIT_PAYMENT, JournalFailure::KIND_CREDIT_PAYMENT_REVERSAL => MemberReceivablePayment::class,
            JournalFailure::KIND_CREDIT_WRITE_OFF => MemberReceivable::class,
            JournalFailure::KIND_CONSIGNMENT_COUNT => ConsignmentCount::class,
            JournalFailure::KIND_CONSIGNMENT_SETTLEMENT, JournalFailure::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL => ConsignmentSettlement::class,
            default => null,
        };

        if ($class === null) {
            return null;
        }

        $query = in_array(SoftDeletes::class, class_uses_recursive($class), true)
            ? $class::withTrashed()
            : $class::query();

        return $query->find($failure->source_id);
    }

    private function stillNeedsJournal(string $kind, Model $source): bool
    {
        return match ($kind) {
            JournalFailure::KIND_POS_SALE => $source->status === 'completed' && ! $source->trashed(),
            JournalFailure::KIND_ORDER_SALE => $source->status === 'completed' && ! $source->trashed(),
            JournalFailure::KIND_CREDIT_PAYMENT => $source->status === MemberReceivablePayment::STATUS_CONFIRMED,
            JournalFailure::KIND_CREDIT_PAYMENT_REVERSAL => $source->status === MemberReceivablePayment::STATUS_CANCELLED,
            JournalFailure::KIND_CREDIT_WRITE_OFF => $source->status === MemberReceivable::STATUS_WRITTEN_OFF,
            JournalFailure::KIND_CONSIGNMENT_COUNT => true,
            JournalFailure::KIND_CONSIGNMENT_SETTLEMENT => ! $source->isCancelled(),
            JournalFailure::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL => $source->isCancelled(),
            default => false,
        };
    }

    private static function labelFor(Model $source): string
    {
        return mb_substr(match (true) {
            $source instanceof PosTransaction => 'Kasir '.$source->transaction_number,
            $source instanceof Order => 'Pesanan '.$source->order_number,
            $source instanceof MemberReceivablePayment => 'Pelunasan '.$source->payment_number,
            $source instanceof MemberReceivable => 'Piutang '.($source->receivable_number ?? '#'.$source->getKey()),
            $source instanceof ConsignmentCount => 'Hitung sisa '.$source->count_number,
            $source instanceof ConsignmentSettlement => 'Bayar penitip '.$source->settlement_number,
            default => class_basename($source).' #'.$source->getKey(),
        }, 0, 120);
    }
}
