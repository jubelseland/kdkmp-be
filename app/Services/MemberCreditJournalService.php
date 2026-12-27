<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\JournalFailure;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\MemberReceivablePayment;
use App\Support\ConcurrentUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Jurnal otomatis belanja kredit anggota (di luar jurnal penjualan, yang dibuat AutoJournalService):
 *
 * - Pelunasan tunai     : Debit 1101 Kas,  Kredit Piutang Usaha
 * - Pelunasan transfer  : Debit 1102 Bank, Kredit Piutang Usaha
 * - Potong simpanan     : Debit 2101 Simpanan Sukarela Anggota, Kredit Piutang Usaha
 * - Kelebihan bayar dikembalikan (retur): Debit Piutang Usaha, Kredit 1101 Kas
 * - Hapus buku          : Debit akun beban pilihan bendahara, Kredit Piutang Usaha
 *
 * Piutang Usaha mengikuti jenis toko: 1103 untuk gerai, 1104 untuk toko pertanian.
 * Jurnal dibuat berstatus draft, sama seperti jurnal otomatis lain, dan diposting oleh bagian pembukuan.
 * Kegagalan jurnal dicatat ke log dan tidak membatalkan transaksi piutangnya.
 */
class MemberCreditJournalService
{
    private ?string $lastError = null;

    public const CASH_ACCOUNT = '1101';

    public const BANK_ACCOUNT = '1102';

    /** Simpanan Sukarela Anggota. */
    public const SAVINGS_ACCOUNT = '2101';

    /**
     * Penanda pada deskripsi transaksi simpanan yang dibuat potong simpanan. AutoJournalService melewati
     * transaksi bertanda ini karena jurnalnya (Debit Simpanan, Kredit Piutang) dibuat di sini.
     */
    public const SAVING_OFFSET_MARKER = '[MEMBER_CREDIT_OFFSET]';

    private const REVERSAL_MARK = 'Pembalikan';

    /** Akun piutang anggota sesuai jenis toko. */
    public static function receivableAccountCode(?string $storeType): string
    {
        return match (strtolower((string) $storeType)) {
            'logistik', 'hasil_pertanian' => '1104',
            default => '1103',
        };
    }

    public function recordPayment(MemberReceivablePayment $payment): ?JournalEntry
    {
        $cashAccount = match (true) {
            $payment->isCash() => self::CASH_ACCOUNT,
            $payment->isSavingDeduction() => self::SAVINGS_ACCOUNT,
            default => self::BANK_ACCOUNT,
        };
        $amount = number_format((float) $payment->amount, 0, ',', '.');

        return $this->create(
            $payment,
            description: "Pelunasan piutang anggota {$payment->member?->full_name} - Rp {$amount}",
            lines: [
                [$cashAccount, (float) $payment->amount, 0.0, 'Penerimaan pelunasan piutang anggota'],
                ...$this->receivableLines($payment, debit: false),
            ],
        );
    }

    public function reversePayment(MemberReceivablePayment $payment): ?JournalEntry
    {
        try {
            return DB::transaction(function () use ($payment): ?JournalEntry {
                $original = $this->findJournal($payment);

                if (! $original || JournalEntry::where('reversal_of_id', $original->id)->exists()) {
                    return null;
                }

                $journal = JournalEntry::create([
                    'cooperative_id' => $payment->cooperative_id,
                    'journal_date' => now()->toDateString(),
                    'description' => self::REVERSAL_MARK.': '.$original->description,
                    'journal_type' => 'auto',
                    'reference_type' => MemberReceivablePayment::class,
                    'reference_id' => $payment->id,
                    'reversal_of_id' => $original->id,
                    'status' => 'draft',
                    'notes' => self::REVERSAL_MARK." pelunasan piutang {$payment->payment_number}: {$payment->cancel_reason}",
                ]);

                foreach ($original->details as $index => $detail) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journal->id,
                        'chart_of_account_id' => $detail->chart_of_account_id,
                        'debit_amount' => $detail->credit_amount,
                        'credit_amount' => $detail->debit_amount,
                        'description' => self::REVERSAL_MARK.': '.($detail->description ?? ''),
                        'order' => $index,
                    ]);
                }

                JournalFailureService::track($payment, JournalFailure::KIND_CREDIT_PAYMENT_REVERSAL, $journal);

                return $journal;
            });
        } catch (\Throwable $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            report($e);
            JournalFailureService::track($payment, JournalFailure::KIND_CREDIT_PAYMENT_REVERSAL, null, $e->getMessage());

            return null;
        }
    }

    public function recordRefund(MemberReceivablePayment $refund): ?JournalEntry
    {
        $source = $refund->source_receivable_id ? MemberReceivable::with('store')->find($refund->source_receivable_id) : null;
        $amount = number_format((float) $refund->amount, 0, ',', '.');

        return $this->create(
            $refund,
            description: "Pengembalian kelebihan bayar piutang anggota {$refund->member?->full_name} - Rp {$amount}",
            lines: [
                [self::receivableAccountCode($source?->store?->store_type), (float) $refund->amount, 0.0, 'Kelebihan bayar piutang anggota'],
                $refund->isSavingDeduction()
                    ? [self::SAVINGS_ACCOUNT, 0.0, (float) $refund->amount, 'Dikembalikan ke Simpanan Sukarela anggota']
                    : [self::CASH_ACCOUNT, 0.0, (float) $refund->amount, 'Uang dikembalikan ke anggota'],
            ],
        );
    }

    public function recordWriteOff(MemberReceivable $receivable): ?JournalEntry
    {
        $receivable->loadMissing(['store', 'member']);
        $expense = ChartOfAccount::query()->find($receivable->write_off_account_id);
        $amount = (float) $receivable->outstanding_amount;

        if (! $expense) {
            Log::error("MemberCreditJournalService: akun beban hapus buku tagihan #{$receivable->id} tidak ditemukan.");
            JournalFailureService::track($receivable, JournalFailure::KIND_CREDIT_WRITE_OFF, null, 'Akun beban hapus buku tidak ditemukan.');

            return null;
        }

        return $this->create(
            $receivable,
            description: "Hapus buku piutang anggota {$receivable->member?->full_name} - Rp ".number_format($amount, 0, ',', '.'),
            lines: [
                [$expense->code, $amount, 0.0, 'Beban piutang tak tertagih', $expense->id],
                [self::receivableAccountCode($receivable->store?->store_type), 0.0, $amount, 'Penghapusan piutang anggota'],
            ],
            notes: "Hapus buku piutang anggota, keputusan pengurus {$receivable->write_off_decision_ref}",
        );
    }

    /**
     * Baris piutang dikelompokkan per akun piutang tagihan yang dilunasi. Hanya alokasi awal (senilai pembayarannya)
     * yang dipakai: jurnal yang dibuat ulang belakangan bisa menemukan alokasi tambahan dari pengalihan karena retur.
     *
     * @return list<array{0: string, 1: float, 2: float, 3: string}>
     */
    private function receivableLines(MemberReceivablePayment $payment, bool $debit): array
    {
        $payment->loadMissing(['allocations.receivable.store']);

        $left = round((float) $payment->amount, 2);

        return $payment->allocations
            ->sortBy('id')
            ->takeWhile(function (MemberReceivableAllocation $allocation) use (&$left): bool {
                $isInitial = $left > 0;
                $left = round($left - (float) $allocation->amount, 2);

                return $isInitial;
            })
            ->groupBy(fn ($allocation): string => self::receivableAccountCode($allocation->receivable?->store?->store_type))
            ->map(fn ($group, string $code): array => [
                $code,
                $debit ? round((float) $group->sum('amount'), 2) : 0.0,
                $debit ? 0.0 : round((float) $group->sum('amount'), 2),
                'Pelunasan piutang anggota',
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{0: string, 1: float, 2: float, 3: string, 4?: int}>  $lines  [kode akun, debit, kredit, keterangan, id akun opsional]
     */
    private function create(MemberReceivablePayment|MemberReceivable $reference, string $description, array $lines, ?string $notes = null): ?JournalEntry
    {
        $this->lastError = null;

        $journal = $this->build($reference, $description, $lines, $notes);

        JournalFailureService::track(
            $reference,
            $reference instanceof MemberReceivable ? JournalFailure::KIND_CREDIT_WRITE_OFF : JournalFailure::KIND_CREDIT_PAYMENT,
            $journal,
            $this->lastError,
        );

        return $journal;
    }

    /**
     * @param  list<array{0: string, 1: float, 2: float, 3: string, 4?: int}>  $lines
     */
    private function build(MemberReceivablePayment|MemberReceivable $reference, string $description, array $lines, ?string $notes = null): ?JournalEntry
    {
        try {
            $debit = round(array_sum(array_column($lines, 1)), 2);
            $credit = round(array_sum(array_column($lines, 2)), 2);

            if ($debit <= 0 || abs($debit - $credit) >= 0.01) {
                Log::error('MemberCreditJournalService: jurnal tidak seimbang untuk '.$reference::class." #{$reference->id}.");
                $this->lastError = 'Jurnal tidak seimbang (debit dan kredit berbeda).';

                return null;
            }

            $accounts = [];
            foreach ($lines as $line) {
                $account = isset($line[4])
                    ? ChartOfAccount::query()->find($line[4])
                    : ChartOfAccount::query()->forCooperative((int) $reference->cooperative_id)->where('code', $line[0])->orderByRaw('cooperative_id IS NULL')->first();

                if (! $account) {
                    Log::error("MemberCreditJournalService: akun {$line[0]} tidak ditemukan untuk ".$reference::class." #{$reference->id}.");
                    $this->lastError = "Akun {$line[0]} belum ada di bagan akun koperasi ini.";

                    return null;
                }

                $accounts[] = $account;
            }

            return DB::transaction(function () use ($reference, $description, $lines, $accounts, $notes): JournalEntry {
                $existing = $this->findJournal($reference);

                if ($existing) {
                    return $existing;
                }

                $journal = JournalEntry::create([
                    'cooperative_id' => $reference->cooperative_id,
                    'journal_date' => now()->toDateString(),
                    'description' => $description,
                    'journal_type' => 'auto',
                    'reference_type' => $reference::class,
                    'reference_id' => $reference->id,
                    'status' => 'draft',
                    'notes' => $notes ?? 'Jurnal otomatis belanja kredit anggota',
                ]);

                foreach ($lines as $index => $line) {
                    JournalEntryDetail::create([
                        'journal_entry_id' => $journal->id,
                        'chart_of_account_id' => $accounts[$index]->id,
                        'debit_amount' => $line[1],
                        'credit_amount' => $line[2],
                        'description' => $line[3],
                        'order' => $index,
                    ]);
                }

                return $journal;
            });
        } catch (\Throwable $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            report($e);
            $this->lastError = $e->getMessage();

            return null;
        }
    }

    private function findJournal(MemberReceivablePayment|MemberReceivable $reference): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('reference_type', $reference::class)
            ->where('reference_id', $reference->id)
            ->whereNull('reversal_of_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
    }
}
