<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Models\ShuPeriodAllocation;
use App\Support\AccountCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk membuat jurnal pembagian SHU dan pencairan
 */
class ShuJournalService
{
    /** Alokasi yang dibagikan ke anggota, selalu lewat utang SHU anggota, apa pun COA pada pengaturannya. */
    private const MEMBER_ALLOCATION_CODES = ['jasa_modal', 'jasa_usaha'];

    /**
     * Kode akun utang SHU yang dikredit jurnal pembagian periode ini, agar pencairan mendebit akun yang sama
     * (jurnal lama memakai 2114, jurnal baru 2117).
     */
    public static function payableAccountCodeForPeriod(ShuPeriod $period): string
    {
        $creditsAccount = fn (string $code): bool => JournalEntry::query()
            ->where('reference_type', ShuPeriod::class)
            ->where('reference_id', $period->id)
            ->whereHas('details', fn ($details) => $details
                ->where('credit_amount', '>', 0)
                ->whereHas('chartOfAccount', fn ($account) => $account->where('code', $code)))
            ->exists();

        if ($creditsAccount(AccountCodes::UTANG_SHU_ANGGOTA)) {
            return AccountCodes::UTANG_SHU_ANGGOTA;
        }

        if ($creditsAccount(AccountCodes::DANA_SHU_LAINNYA)
            || ! ChartOfAccount::where('code', AccountCodes::UTANG_SHU_ANGGOTA)->exists()) {
            return AccountCodes::DANA_SHU_LAINNYA;
        }

        return AccountCodes::UTANG_SHU_ANGGOTA;
    }

    /**
     * Buat jurnal pembagian SHU berdasarkan alokasi.
     *
     * Debit SHU (3106). Kredit: tiap alokasi sesuai COA-nya; bagian anggota (Jasa Modal dan Jasa Usaha)
     * ke utang SHU anggota sebesar yang benar-benar dibagikan ke anggota; selisihnya (bagian non anggota,
     * pot unit tanpa penerima, pembulatan) masuk cadangan umum. Tanggal jurnal = tanggal RAT bila diisi.
     *
     * @throws \Exception
     */
    public function createDistributionJournal(ShuPeriod $period, ?int $createdBy = null): ?JournalEntry
    {
        // Validasi periode sudah dibagikan
        if ($period->status !== 'distributed') {
            throw new \Exception("Periode SHU belum dibagikan. Status: {$period->status}");
        }

        if ((float) $period->shu_amount <= 0) {
            throw new \Exception("SHU periode {$period->period_year} nol atau negatif, jurnal pembagian tidak dapat dibuat.");
        }

        // Cek apakah jurnal sudah ada
        $existingJournal = JournalEntry::where('reference_type', ShuPeriod::class)
            ->where('reference_id', $period->id)
            ->where('journal_type', 'general')
            ->first();

        if ($existingJournal) {
            Log::info("ShuJournalService: Jurnal pembagian SHU sudah ada untuk periode {$period->period_year}: {$existingJournal->journal_number}");

            return $existingJournal;
        }

        $allocations = $period->allocations()
            ->with('chartOfAccount')
            ->orderBy('order')
            ->get();

        if ($allocations->isEmpty()) {
            throw new \Exception("Data alokasi SHU belum tersedia untuk periode {$period->period_year}. Silakan hitung ulang SHU terlebih dahulu.");
        }

        $memberAllocations = $allocations->filter(fn (ShuPeriodAllocation $allocation) => in_array($allocation->allocation_code, self::MEMBER_ALLOCATION_CODES, true));
        $otherAllocations = $allocations->reject(fn (ShuPeriodAllocation $allocation) => in_array($allocation->allocation_code, self::MEMBER_ALLOCATION_CODES, true));

        $shuAccount = AutoJournalService::accountFor(AccountCodes::SHU, $period->cooperative_id);
        if (! $shuAccount) {
            throw new \Exception('Akun SHU (3106 - Sisa Hasil Usaha) tidak ditemukan.');
        }

        // Utang SHU anggota (2117); koperasi yang belum punya akun ini memakai 2114 lama.
        $payableAccount = AutoJournalService::accountFor(AccountCodes::UTANG_SHU_ANGGOTA, $period->cooperative_id)
            ?? AutoJournalService::accountFor(AccountCodes::DANA_SHU_LAINNYA, $period->cooperative_id);
        if (! $payableAccount) {
            throw new \Exception('Akun 2117 (Utang SHU Anggota) tidak ditemukan untuk Jasa Modal dan Jasa Usaha.');
        }

        $memberAllocationTotal = round((float) $memberAllocations->sum('amount'), 2);
        $distributedTotal = round((float) ShuDistribution::query()
            ->where('shu_period_id', $period->id)
            ->where('status', '!=', 'cancelled')
            ->sum('total_amount'), 2);

        if ($distributedTotal - $memberAllocationTotal > 0.01) {
            throw new \Exception("Total pembagian ke anggota (Rp {$distributedTotal}) melebihi alokasi Jasa Modal dan Jasa Usaha (Rp {$memberAllocationTotal}). Bagikan ulang SHU terlebih dahulu.");
        }

        $undistributed = max(0.0, round($memberAllocationTotal - $distributedTotal, 2));

        $reserveAccount = null;
        if ($undistributed > 0.0) {
            $reserveAccount = $allocations->firstWhere('allocation_code', 'cadangan_umum')?->chartOfAccount
                ?? AutoJournalService::accountFor(AccountCodes::CADANGAN_UMUM, $period->cooperative_id);

            if (! $reserveAccount) {
                throw new \Exception('Akun Cadangan Umum (3104) tidak ditemukan untuk menampung SHU yang tidak dibagikan ke anggota.');
            }
        }

        return DB::transaction(function () use ($period, $otherAllocations, $shuAccount, $payableAccount, $distributedTotal, $undistributed, $reserveAccount) {
            $journalEntry = JournalEntry::create([
                'cooperative_id' => $period->cooperative_id,
                'journal_date' => $period->rat_date ?? now(),
                'journal_type' => 'general',
                'status' => 'draft', // Draft, harus di-post manual
                'description' => "Jurnal Pembagian SHU Tahun {$period->period_year}",
                'reference_type' => ShuPeriod::class,
                'reference_id' => $period->id,
                'notes' => "Jurnal otomatis pembagian SHU untuk periode {$period->period_year}",
            ]);

            $totalCredit = 0.0;
            $order = 0;

            $credit = function (ChartOfAccount $account, float $amount, string $description) use ($journalEntry, &$totalCredit, &$order): void {
                if ($amount <= 0) {
                    return;
                }

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $account->id,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'description' => $description,
                    'order' => $order++,
                ]);

                $totalCredit += $amount;
            };

            JournalEntryDetail::create([
                'journal_entry_id' => $journalEntry->id,
                'chart_of_account_id' => $shuAccount->id,
                'debit_amount' => $period->shu_amount,
                'credit_amount' => 0,
                'description' => "Pembagian SHU Tahun {$period->period_year}",
                'order' => $order++,
            ]);

            foreach ($otherAllocations as $allocation) {
                $amount = (float) $allocation->amount;
                // Alokasi tanpa COA (mis. dana pengurus) ditampung di dana-dana SHU lainnya.
                $account = $allocation->chartOfAccount
                    ?? AutoJournalService::accountFor(AccountCodes::DANA_SHU_LAINNYA, $period->cooperative_id)
                    ?? $payableAccount;

                $credit($account, $amount, "Alokasi {$allocation->allocation_name} ({$allocation->percentage}%)");
            }

            $credit($payableAccount, $distributedTotal, 'Jasa Modal dan Jasa Usaha yang dibagikan ke anggota');

            if ($reserveAccount) {
                $credit($reserveAccount, $undistributed, 'SHU yang tidak dibagikan ke anggota (bagian non anggota, pot tanpa penerima, pembulatan)');
            }

            if (abs((float) $period->shu_amount - $totalCredit) > 0.01) {
                Log::error("ShuJournalService: Jurnal tidak balance. Debit: {$period->shu_amount}, Credit: {$totalCredit}");
                throw new \Exception("Jurnal tidak balance. Debit: {$period->shu_amount}, Credit: {$totalCredit}");
            }

            Log::info("ShuJournalService: Jurnal pembagian SHU berhasil dibuat untuk periode {$period->period_year}. Journal: {$journalEntry->journal_number}");

            return $journalEntry;
        });
    }
}
