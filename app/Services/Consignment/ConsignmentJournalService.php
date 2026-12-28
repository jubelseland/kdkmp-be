<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Models\ConsignmentCount;
use App\Models\ConsignmentSettlement;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\JournalFailure;
use App\Services\AutoJournalService;
use App\Services\JournalFailureService;
use App\Support\AccountCodes;
use App\Support\ConcurrentUpdate;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Jurnal otomatis konsinyasi di luar penjualan (jurnal penjualannya dibuat AutoJournalService):
 *
 * - Hilang atau rusak karena toko : Debit 5401 Beban Lainnya, Kredit 2107 Utang Konsinyasi
 * - Kelebihan di rak              : Debit 2107, Kredit 5401
 * - Penitip dibayar               : Debit 2107, Kredit 1101 Kas, 1102 Bank, atau 2101 Simpanan Sukarela
 *
 * Titip masuk, retur ke penitip, serta kedaluwarsa dan rusak wajar tidak dijurnal: barangnya bukan milik koperasi.
 * Jurnal berstatus draf. Kegagalannya masuk daftar jurnal gagal dan tidak membatalkan hitungan atau pembayarannya.
 */
class ConsignmentJournalService
{
    /**
     * Penanda pada deskripsi transaksi simpanan hasil pembayaran penitip. Jurnalnya (Debit 2107, Kredit 2101)
     * dibuat di sini, bukan sebagai setoran kas.
     */
    public const PAYOUT_MARKER = '[CONSIGNMENT_PAYOUT]';

    private const REVERSAL_MARK = 'Pembalikan';

    /** Ganti rugi dan kelebihan dari satu hitungan. Null bila hitungannya tidak mengubah hak penitip. */
    public function recordCount(ConsignmentCount $count): ?JournalEntry
    {
        $count->loadMissing(['items', 'member']);
        $compensation = round((float) $count->items->sum('compensation_amount'), 2);
        $surplus = round((float) $count->items->sum('surplus_amount'), 2);
        $lines = [];

        if ($compensation > 0) {
            $lines[] = [AccountCodes::BEBAN_LAINNYA, $compensation, 0.0, 'Ganti rugi barang titipan hilang atau rusak karena toko'];
            $lines[] = [AccountCodes::UTANG_KONSINYASI, 0.0, $compensation, 'Hak penitip dari ganti rugi'];
        }

        if ($surplus > 0) {
            $lines[] = [AccountCodes::UTANG_KONSINYASI, $surplus, 0.0, 'Hak penitip berkurang karena barang lebih banyak di rak'];
            $lines[] = [AccountCodes::BEBAN_LAINNYA, 0.0, $surplus, 'Barang titipan lebih banyak dari catatan'];
        }

        if ($lines === []) {
            return null;
        }

        return $this->create(
            $count,
            JournalFailure::KIND_CONSIGNMENT_COUNT,
            "Hitung sisa titipan {$count->member?->full_name} - {$count->count_number}",
            $lines,
        );
    }

    public function recordSettlement(ConsignmentSettlement $settlement): ?JournalEntry
    {
        $settlement->loadMissing('member');
        $amount = round((float) $settlement->amount, 2);

        [$account, $label] = match ($settlement->method) {
            ConsignmentSettlement::METHOD_BANK_TRANSFER => [AccountCodes::BANK, 'Transfer ke penitip'],
            ConsignmentSettlement::METHOD_SAVING_DEPOSIT => [AccountCodes::SIMPANAN_SUKARELA, 'Masuk Simpanan Sukarela penitip'],
            default => [AccountCodes::KAS, 'Tunai ke penitip'],
        };

        return $this->create(
            $settlement,
            JournalFailure::KIND_CONSIGNMENT_SETTLEMENT,
            "Pembayaran penitip {$settlement->member?->full_name} - Rp ".number_format($amount, 0, ',', '.'),
            [
                [AccountCodes::UTANG_KONSINYASI, $amount, 0.0, 'Hak penitip dibayar'],
                [$account, 0.0, $amount, $label],
            ],
        );
    }

    /** Balik jurnal pembayaran yang dibatalkan. Null bila jurnal aslinya memang belum pernah ada. */
    public function reverseSettlement(ConsignmentSettlement $settlement): ?JournalEntry
    {
        try {
            $journal = DB::transaction(function () use ($settlement): ?JournalEntry {
                $original = $this->originalJournal($settlement);

                if (! $original) {
                    return null;
                }

                $existing = JournalEntry::query()->where('reversal_of_id', $original->id)->first();

                if ($existing) {
                    return $existing;
                }

                $journal = JournalEntry::create([
                    'cooperative_id' => $settlement->cooperative_id,
                    'journal_date' => now()->toDateString(),
                    'description' => self::REVERSAL_MARK.': '.$original->description,
                    'journal_type' => 'auto',
                    'reference_type' => ConsignmentSettlement::class,
                    'reference_id' => $settlement->id,
                    'reversal_of_id' => $original->id,
                    'status' => 'draft',
                    'notes' => mb_substr(self::REVERSAL_MARK." pembayaran penitip {$settlement->settlement_number}: {$settlement->cancel_reason}", 0, 500),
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

                return $journal;
            });

            if ($journal) {
                JournalFailureService::track($settlement, JournalFailure::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL, $journal);
            }

            return $journal;
        } catch (Throwable $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            report($e);
            JournalFailureService::track($settlement, JournalFailure::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL, null, $e->getMessage());

            return null;
        }
    }

    /**
     * @param  list<array{0: string, 1: float, 2: float, 3: string}>  $lines  [kode akun, debit, kredit, keterangan]
     */
    private function create(ConsignmentCount|ConsignmentSettlement $source, string $kind, string $description, array $lines): ?JournalEntry
    {
        try {
            $journal = DB::transaction(function () use ($source, $description, $lines): JournalEntry {
                $existing = $this->originalJournal($source);

                if ($existing) {
                    return $existing;
                }

                $journal = JournalEntry::create([
                    'cooperative_id' => $source->cooperative_id,
                    'journal_date' => ($source instanceof ConsignmentCount ? $source->counted_at : $source->paid_at)->toDateString(),
                    'description' => mb_substr($description, 0, 255),
                    'journal_type' => 'auto',
                    'reference_type' => $source::class,
                    'reference_id' => $source->id,
                    'status' => 'draft',
                    'notes' => 'Jurnal otomatis titipan anggota',
                ]);

                foreach ($lines as $index => [$code, $debit, $credit, $label]) {
                    $account = AutoJournalService::accountFor($code, (int) $source->cooperative_id)
                        ?? throw new RuntimeException("Akun {$code} belum ada di bagan akun koperasi ini.");

                    JournalEntryDetail::create([
                        'journal_entry_id' => $journal->id,
                        'chart_of_account_id' => $account->id,
                        'debit_amount' => $debit,
                        'credit_amount' => $credit,
                        'description' => $label,
                        'order' => $index,
                    ]);
                }

                AutoJournalService::assertBalanced($journal);

                return $journal;
            });

            JournalFailureService::track($source, $kind, $journal);

            return $journal;
        } catch (Throwable $e) {
            ConcurrentUpdate::rethrowInsideTransaction($e);
            report($e);
            JournalFailureService::track($source, $kind, null, $e->getMessage());

            return null;
        }
    }

    private function originalJournal(ConsignmentCount|ConsignmentSettlement $source): ?JournalEntry
    {
        return JournalEntry::query()
            ->with('details')
            ->where('reference_type', $source::class)
            ->where('reference_id', $source->id)
            ->whereNull('reversal_of_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
    }
}
