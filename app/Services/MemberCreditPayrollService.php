<?php

namespace App\Services;

use App\Models\MemberCreditPayrollBatch;
use App\Models\MemberCreditPayrollItem;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pelunasan belanja kredit dengan potong gaji (fase 3, usulan A10).
 *
 * 1. buatDaftar: tagihan yang sudah jatuh tempo dikumpulkan per pemberi kerja menjadi satu daftar (batch).
 * 2. Daftar diekspor dan dikirim ke pemberi kerja, yang memotong gaji anggota.
 * 3. importHasil: hasil potongan diimpor. Semua baris diperiksa dulu; bila ada yang salah, tidak ada yang dicatat.
 *    Tiap potongan menjadi pelunasan (jurnal Debit 1102 Bank, Kredit Piutang) dan melunasi tagihan tertua dulu.
 */
class MemberCreditPayrollService
{
    public function __construct(private readonly MemberCreditService $credit) {}

    /**
     * Kumpulkan tagihan jatuh tempo menjadi satu daftar. Anggota yang masih ada di daftar lain yang
     * menunggu hasil tidak dimasukkan lagi, supaya tidak ditagih dua kali.
     */
    public function createBatch(int $cooperativeId, string $employerName, CarbonInterface $dueUntil, User $actor, ?string $notes = null): MemberCreditPayrollBatch
    {
        $employerName = trim($employerName);

        if ($employerName === '') {
            throw new RuntimeException('Nama pemberi kerja wajib diisi.');
        }

        if ($actor->cooperative_id && (int) $actor->cooperative_id !== $cooperativeId) {
            throw new RuntimeException('Daftar hanya bisa dibuat untuk koperasi Anda sendiri.');
        }

        return DB::transaction(function () use ($cooperativeId, $employerName, $dueUntil, $actor, $notes): MemberCreditPayrollBatch {
            $pendingMemberIds = MemberCreditPayrollItem::query()
                ->whereHas('batch', fn ($query) => $query
                    ->where('cooperative_id', $cooperativeId)
                    ->where('status', MemberCreditPayrollBatch::STATUS_EXPORTED))
                ->pluck('member_id');

            $billed = MemberReceivable::query()
                ->where('cooperative_id', $cooperativeId)
                ->open()
                ->whereDate('due_date', '<=', $dueUntil->toDateString())
                ->whereNotIn('member_id', $pendingMemberIds)
                ->selectRaw('member_id, SUM(outstanding_amount) as total')
                ->groupBy('member_id')
                ->having('total', '>', 0)
                ->pluck('total', 'member_id');

            if ($billed->isEmpty()) {
                throw new RuntimeException('Tidak ada tagihan jatuh tempo yang bisa dimasukkan ke daftar potong gaji.');
            }

            $batch = MemberCreditPayrollBatch::create([
                'cooperative_id' => $cooperativeId,
                'batch_number' => $this->batchNumber($cooperativeId),
                'employer_name' => $employerName,
                'due_until' => $dueUntil->toDateString(),
                'status' => MemberCreditPayrollBatch::STATUS_EXPORTED,
                'total_billed' => round((float) $billed->sum(), 2),
                'notes' => filled($notes) ? trim($notes) : null,
                'created_by' => $actor->id,
            ]);

            foreach ($billed as $memberId => $total) {
                $batch->items()->create(['member_id' => $memberId, 'billed_amount' => round((float) $total, 2)]);
            }

            return $batch;
        });
    }

    /**
     * Baris ekspor untuk pemberi kerja: kolom "Dipotong" dikosongkan agar diisi pemberi kerja.
     *
     * @return list<list<mixed>>
     */
    public function exportRows(MemberCreditPayrollBatch $batch): array
    {
        return $batch->items()->with('member')->get()
            ->sortBy(fn (MemberCreditPayrollItem $item): string => (string) $item->member?->full_name)
            ->map(fn (MemberCreditPayrollItem $item): array => [
                $item->member?->member_number,
                $item->member?->full_name,
                (float) $item->billed_amount,
                $item->deducted_amount !== null ? (float) $item->deducted_amount : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Catat hasil potongan. Kolom yang dipakai: "Nomor Anggota" dan "Dipotong" (kosong atau 0 = tidak terpotong).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function importResults(MemberCreditPayrollBatch $batch, array $rows, User $actor): MemberCreditPayrollBatch
    {
        if ($actor->cooperative_id && (int) $actor->cooperative_id !== (int) $batch->cooperative_id) {
            throw new RuntimeException('Daftar ini bukan milik koperasi Anda.');
        }

        return DB::transaction(function () use ($batch, $rows, $actor): MemberCreditPayrollBatch {
            $batch = MemberCreditPayrollBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status !== MemberCreditPayrollBatch::STATUS_EXPORTED) {
                throw new RuntimeException('Hasil potongan untuk daftar ini sudah diimpor atau daftarnya dibatalkan.');
            }

            $items = $batch->items()->with('member')->get()->keyBy(fn (MemberCreditPayrollItem $item): string => mb_strtolower((string) $item->member?->member_number));
            [$amounts, $errors] = $this->readRows($rows, $items);

            // Sisa tagihan sekarang bisa lebih kecil dari yang ditagihkan (mis. sudah bayar tunai). Potongan yang
            // melebihi sisa tagihan ditolak, supaya pemberi kerja tidak kelebihan memotong tanpa diketahui.
            foreach ($amounts as $key => $amount) {
                $item = $items[$key];
                $outstanding = $this->credit->outstandingTotal((int) $item->member_id);

                if ($amount > $outstanding + 0.001) {
                    $errors[] = "{$item->member->full_name} ({$item->member->member_number}): dipotong Rp ".number_format($amount, 0, ',', '.').' tetapi sisa tagihan sekarang Rp '.number_format($outstanding, 0, ',', '.').'.';
                }
            }

            if ($errors !== []) {
                throw new RuntimeException("Hasil potongan tidak diimpor. Perbaiki berkas lalu impor ulang:\n- ".implode("\n- ", array_slice($errors, 0, 15)).(count($errors) > 15 ? "\n- dan ".(count($errors) - 15).' kesalahan lain.' : ''));
            }

            $total = 0.0;

            foreach ($items as $key => $item) {
                $amount = $amounts[$key] ?? 0.0;
                $payment = null;

                if ($amount > 0) {
                    $payment = $this->credit->receivePayment(
                        $item->member,
                        $amount,
                        MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION,
                        $actor,
                        "payroll-{$batch->id}-{$item->member_id}",
                        $batch->batch_number,
                        'Potong gaji '.$batch->employer_name,
                    );
                    $total += $amount;
                }

                $item->forceFill(['deducted_amount' => $amount, 'payment_id' => $payment?->id])->save();
            }

            $batch->forceFill([
                'status' => MemberCreditPayrollBatch::STATUS_IMPORTED,
                'total_deducted' => round($total, 2),
                'imported_at' => now(),
                'imported_by' => $actor->id,
            ])->save();

            return $batch;
        });
    }

    /** Daftar yang belum diisi hasilnya boleh dibatalkan; yang sudah diimpor dikoreksi lewat pembatalan pelunasan. */
    public function cancelBatch(MemberCreditPayrollBatch $batch, User $actor, string $reason): MemberCreditPayrollBatch
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new RuntimeException('Alasan pembatalan wajib diisi.');
        }

        if ($actor->cooperative_id && (int) $actor->cooperative_id !== (int) $batch->cooperative_id) {
            throw new RuntimeException('Daftar ini bukan milik koperasi Anda.');
        }

        return DB::transaction(function () use ($batch, $actor, $reason): MemberCreditPayrollBatch {
            $batch = MemberCreditPayrollBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status !== MemberCreditPayrollBatch::STATUS_EXPORTED) {
                throw new RuntimeException('Hanya daftar yang menunggu hasil potongan yang bisa dibatalkan.');
            }

            $batch->forceFill([
                'status' => MemberCreditPayrollBatch::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
            ])->save();

            return $batch;
        });
    }

    /**
     * @param  Collection<string, MemberCreditPayrollItem>  $items
     * @return array{0: array<string, float>, 1: list<string>}
     */
    private function readRows(array $rows, Collection $items): array
    {
        $amounts = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // baris 1 adalah judul kolom
            $number = trim((string) ($row['nomor_anggota'] ?? ''));

            if ($number === '') {
                continue;
            }

            $key = mb_strtolower($number);

            if (! $items->has($key)) {
                $errors[] = "Baris {$line}: nomor anggota {$number} tidak ada di daftar ini.";

                continue;
            }

            if (array_key_exists($key, $amounts)) {
                $errors[] = "Baris {$line}: nomor anggota {$number} muncul lebih dari sekali.";

                continue;
            }

            $raw = $row['dipotong'] ?? null;
            $amount = $this->parseAmount($raw);

            if ($amount === null) {
                $errors[] = "Baris {$line}: jumlah potongan \"{$raw}\" bukan angka yang valid.";

                continue;
            }

            if ($amount < 0) {
                $errors[] = "Baris {$line}: jumlah potongan tidak boleh minus.";

                continue;
            }

            $billed = (float) $items[$key]->billed_amount;

            if ($amount > $billed + 0.001) {
                $errors[] = "Baris {$line}: {$number} dipotong Rp ".number_format($amount, 0, ',', '.').' melebihi tagihan Rp '.number_format($billed, 0, ',', '.').'.';

                continue;
            }

            $amounts[$key] = round($amount, 2);
        }

        return [$amounts, $errors];
    }

    private function parseAmount(mixed $raw): ?float
    {
        if ($raw === null || trim((string) $raw) === '') {
            return 0.0;
        }

        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        $text = preg_replace('/[Rp\s]/i', '', (string) $raw);

        // "1.250.000" atau "1.250.000,50" (format Indonesia) dan "1250000.5" (format berkas).
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $text)) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    private function batchNumber(int $cooperativeId): string
    {
        $prefix = 'PGJ'.now()->format('Ymd');
        $count = MemberCreditPayrollBatch::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('batch_number', 'like', $prefix.'%')
            ->count();

        return $prefix.str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT);
    }
}
