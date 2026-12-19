<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\ShuPeriod;
use App\Models\ShuPeriodAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk membuat jurnal pembagian SHU dan pencairan
 */
class ShuJournalService
{
    /**
     * Buat jurnal pembagian SHU berdasarkan alokasi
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

        $allocationsWithCoa = $allocations->filter(fn (ShuPeriodAllocation $allocation) => $allocation->chart_of_account_id !== null);
        $allocationsWithoutCoa = $allocations->filter(fn (ShuPeriodAllocation $allocation) => $allocation->chart_of_account_id === null);

        // Akun SHU (3106 - Sisa Hasil Usaha)
        $shuAccount = ChartOfAccount::where('code', '3106')->first();
        if (! $shuAccount) {
            throw new \Exception('Akun SHU (3106 - Sisa Hasil Usaha) tidak ditemukan.');
        }

        // Akun untuk Jasa Modal dan Jasa Usaha (2114 - Dana-dana SHU lainnya atau akun khusus)
        // Jika tidak ada, gunakan 2114 sebagai default
        $jasaAccount = ChartOfAccount::where('code', '2114')->first();
        if (! $jasaAccount) {
            throw new \Exception('Akun 2114 (Dana-dana SHU lainnya) tidak ditemukan untuk Jasa Modal dan Jasa Usaha.');
        }

        return DB::transaction(function () use (
            $period,
            $allocationsWithCoa,
            $allocationsWithoutCoa,
            $shuAccount,
            $jasaAccount

        ) {
            // Buat journal entry (journal_number akan auto-generate)
            $journalEntry = JournalEntry::create([
                'cooperative_id' => $period->cooperative_id,
                'journal_date' => now(),
                'journal_type' => 'general',
                'status' => 'draft', // Draft, harus di-post manual
                'description' => "Jurnal Pembagian SHU Tahun {$period->period_year}",
                'reference_type' => ShuPeriod::class,
                'reference_id' => $period->id,
                'notes' => "Jurnal otomatis pembagian SHU untuk periode {$period->period_year}",
            ]);

            $totalCredit = 0;
            $order = 0;

            // Debit: Akun SHU (3106)
            JournalEntryDetail::create([
                'journal_entry_id' => $journalEntry->id,
                'chart_of_account_id' => $shuAccount->id,
                'debit_amount' => $period->shu_amount,
                'credit_amount' => 0,
                'description' => "Pembagian SHU Tahun {$period->period_year}",
                'order' => $order++,
            ]);

            // Credit: Alokasi yang punya COA mapping
            foreach ($allocationsWithCoa as $allocation) {
                $allocationAmount = $allocation->amount;

                if ($allocationAmount <= 0) {
                    continue;
                }

                $coa = $allocation->chartOfAccount;
                if (! $coa) {
                    Log::warning("ShuJournalService: COA tidak ditemukan untuk alokasi {$allocation->allocation_name}");

                    continue;
                }

                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $coa->id,
                    'debit_amount' => 0,
                    'credit_amount' => $allocationAmount,
                    'description' => "Alokasi {$allocation->allocation_name} ({$allocation->percentage}%)",
                    'order' => $order++,
                ]);

                $totalCredit += $allocationAmount;
            }

            // Credit: Jasa Modal dan Jasa Usaha (yang tidak punya COA mapping, dibagikan ke anggota)
            $jasaTotal = 0;
            foreach ($allocationsWithoutCoa as $allocation) {
                if ($allocation->amount > 0) {
                    $jasaTotal += $allocation->amount;
                }
            }

            if ($jasaTotal > 0) {
                // Credit ke akun 2114 (Dana-dana SHU lainnya) untuk Jasa Modal dan Jasa Usaha
                JournalEntryDetail::create([
                    'journal_entry_id' => $journalEntry->id,
                    'chart_of_account_id' => $jasaAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $jasaTotal,
                    'description' => 'Alokasi Jasa Modal dan Jasa Usaha (dibagikan ke anggota)',
                    'order' => $order++,
                ]);

                $totalCredit += $jasaTotal;
            }

            // Validasi balance
            if (abs($period->shu_amount - $totalCredit) > 0.01) {
                Log::error("ShuJournalService: Jurnal tidak balance. Debit: {$period->shu_amount}, Credit: {$totalCredit}");
                throw new \Exception("Jurnal tidak balance. Debit: {$period->shu_amount}, Credit: {$totalCredit}");
            }

            Log::info("ShuJournalService: Jurnal pembagian SHU berhasil dibuat untuk periode {$period->period_year}. Journal: {$journalEntry->journal_number}");

            return $journalEntry;
        });
    }
}
