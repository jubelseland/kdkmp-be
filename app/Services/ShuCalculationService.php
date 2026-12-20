<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\ShuAllocationSetting;
use App\Models\ShuPeriod;
use App\Support\ShuAllocationCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk menghitung SHU dari laporan PHU
 */
class ShuCalculationService
{
    protected FinancialReportService $financialReportService;

    public function __construct(FinancialReportService $financialReportService)
    {
        $this->financialReportService = $financialReportService;
    }

    /**
     * Hitung SHU untuk periode tertentu
     *
     * @param  Carbon|string  $startDate
     * @param  Carbon|string  $endDate
     *
     * @throws \Exception
     */
    public function calculateShu(
        int $cooperativeId,
        int $periodYear,
        $startDate,
        $endDate,
        ?int $calculatedBy = null,
        ?string $notes = null
    ): ShuPeriod {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        // Validasi periode tidak overlap dengan periode yang sudah ada
        $existingPeriod = ShuPeriod::where('cooperative_id', $cooperativeId)
            ->where('period_year', $periodYear)
            ->where('status', '!=', 'closed')
            ->first();

        if ($existingPeriod) {
            throw new \Exception("Periode SHU untuk tahun {$periodYear} sudah ada dan belum ditutup.");
        }

        // Validasi tanggal
        if ($startDate->year != $periodYear || $endDate->year != $periodYear) {
            throw new \Exception("Tanggal periode harus sesuai dengan tahun periode ({$periodYear}).");
        }

        app(JournalEntryService::class)->assertNoDraftJournals($cooperativeId, $startDate, $endDate, 'Hitung SHU');
        $this->assertNoUndistributedEarlierPeriod($cooperativeId, $periodYear);

        // Ambil data income statement dari FinancialReportService
        $incomeStatement = $this->financialReportService->getIncomeStatement(
            $cooperativeId,
            $startDate,
            $endDate
        );

        $allocationSetting = $this->getActiveAllocationSetting($cooperativeId);

        // Hitung SHU dari income statement (PHU): laba sebelum pajak, pajak, laba bersih.
        // Pajak wajib sudah dijurnal (5210) bila koperasi untung; lihat resolveFigures().
        ['totalRevenue' => $totalRevenue, 'totalCOGS' => $totalCOGS, 'totalExpenses' => $totalExpenses, 'shuBeforeTax' => $shuBeforeTax, 'taxAmount' => $taxAmount, 'shuAmount' => $shuAmount, 'priorLossOffset' => $priorLossOffset] = $this->resolveFigures($incomeStatement, $periodYear, $cooperativeId, $startDate);

        // Pastikan SHU tidak negatif (jika negatif, berarti rugi)
        if ($shuAmount < 0) {
            Log::warning("ShuCalculationService: SHU negatif (rugi) untuk periode {$periodYear}: {$shuAmount}");
            // Tetap simpan, tapi dengan catatan
        }

        return DB::transaction(function () use (
            $cooperativeId,
            $periodYear,
            $startDate,
            $endDate,
            $totalRevenue,
            $totalCOGS,
            $totalExpenses,
            $shuBeforeTax,
            $taxAmount,
            $shuAmount,
            $priorLossOffset,
            $allocationSetting,
            $calculatedBy,
            $notes
        ) {
            $periodAttributes = [
                'cooperative_id' => $cooperativeId,
                'period_year' => $periodYear,
                'period_start_date' => $startDate,
                'period_end_date' => $endDate,
                'total_revenue' => $totalRevenue,
                'total_cogs' => $totalCOGS,
                'total_expense' => $totalExpenses,
                'shu_before_tax' => $shuBeforeTax,
                'tax_amount' => $taxAmount,
                'shu_amount' => $shuAmount,
                'prior_loss_offset' => $priorLossOffset,
                'status' => 'calculated',
                'calculated_at' => now(),
                'calculated_by' => $calculatedBy ?? Auth::id(),
                'notes' => $notes,
            ];

            $trashedPeriod = ShuPeriod::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->first();

            if ($trashedPeriod) {
                $trashedPeriod->restore();
                $trashedPeriod->update($periodAttributes);
                $period = $trashedPeriod->refresh();
                $period->allocations()->delete();
            } else {
                $period = ShuPeriod::create($periodAttributes);
            }

            $this->syncPeriodAllocations($period, $allocationSetting);

            Log::info("ShuCalculationService: SHU berhasil dihitung untuk periode {$periodYear}. SHU Sebelum Pajak: {$shuBeforeTax}, Pajak: {$taxAmount}, SHU Setelah Pajak: {$shuAmount}");

            return $period;
        });
    }

    /**
     * SHU tahun sebelumnya yang laba dan belum dibagikan harus diselesaikan dulu (dibagikan lewat RAT),
     * agar tidak ada dua tahun SHU yang menggantung. Periode rugi tidak menghalangi karena memang tak dibagikan.
     *
     * @throws \Exception
     */
    protected function assertNoUndistributedEarlierPeriod(int $cooperativeId, int $periodYear): void
    {
        $pending = ShuPeriod::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('period_year', '<', $periodYear)
            ->whereIn('status', ['draft', 'calculated'])
            ->where('shu_amount', '>', 0)
            ->orderBy('period_year')
            ->first();

        if ($pending) {
            throw new \Exception("SHU tahun {$pending->period_year} masih berstatus {$pending->status} dan belum dibagikan. Bagikan SHU tahun tersebut terlebih dahulu sebelum menghitung SHU tahun {$periodYear}.");
        }
    }

    /**
     * Recalculate SHU untuk periode yang sudah ada
     *
     * @throws \Exception
     */
    public function recalculateShu(ShuPeriod $period, ?int $calculatedBy = null): ShuPeriod
    {
        if (! $period->canBeCalculated() && $period->status !== 'calculated') {
            throw new \Exception("Periode SHU tidak dapat dihitung ulang. Status: {$period->status}");
        }

        app(JournalEntryService::class)->assertNoDraftJournals($period->cooperative_id, $period->period_start_date, $period->period_end_date, 'Hitung SHU');
        $this->assertNoUndistributedEarlierPeriod($period->cooperative_id, (int) $period->period_year);

        // Ambil data income statement
        $incomeStatement = $this->financialReportService->getIncomeStatement(
            $period->cooperative_id,
            $period->period_start_date,
            $period->period_end_date
        );

        ['totalRevenue' => $totalRevenue, 'totalCOGS' => $totalCOGS, 'totalExpenses' => $totalExpenses, 'shuBeforeTax' => $shuBeforeTax, 'taxAmount' => $taxAmount, 'shuAmount' => $shuAmount, 'priorLossOffset' => $priorLossOffset] = $this->resolveFigures($incomeStatement, (int) $period->period_year, $period->cooperative_id, Carbon::parse($period->period_start_date));

        $allocationSetting = $this->getActiveAllocationSetting($period->cooperative_id);

        return DB::transaction(function () use (
            $period,
            $totalRevenue,
            $totalCOGS,
            $totalExpenses,
            $shuBeforeTax,
            $taxAmount,
            $shuAmount,
            $priorLossOffset,
            $allocationSetting,
            $calculatedBy
        ) {
            $period->update([
                'total_revenue' => $totalRevenue,
                'total_cogs' => $totalCOGS,
                'total_expense' => $totalExpenses,
                'shu_before_tax' => $shuBeforeTax,
                'tax_amount' => $taxAmount,
                'shu_amount' => $shuAmount,
                'prior_loss_offset' => $priorLossOffset,
                'status' => 'calculated',
                'calculated_at' => now(),
                'calculated_by' => $calculatedBy ?? Auth::id(),
            ]);

            $this->syncPeriodAllocations($period, $allocationSetting);

            Log::info("ShuCalculationService: SHU berhasil dihitung ulang untuk periode {$period->period_year}. SHU Sebelum Pajak: {$shuBeforeTax}, Pajak: {$taxAmount}, SHU Setelah Pajak: {$shuAmount}");

            return $period->fresh();
        });
    }

    /**
     * Ambil angka PHU dari laporan laba rugi. Bila koperasi untung, pajak harus sudah dijurnal dan
     * diposting ke Beban Pajak (5210); estimasi dari pendapatan tidak dipakai lagi karena angkanya
     * bisa berbeda dengan jurnal yang nanti dibuat. Bila rugi, tidak ada pajak.
     *
     * @param  array<string, mixed>  $incomeStatement
     * @return array{totalRevenue: float, totalCOGS: float, totalExpenses: float, shuBeforeTax: float, taxAmount: float, shuAmount: float}
     *
     * @throws \Exception
     */
    protected function resolveFigures(array $incomeStatement, int $periodYear, int $cooperativeId, Carbon $startDate): array
    {
        $totalRevenue = (float) ($incomeStatement['total_revenue'] ?? 0);
        $totalCOGS = (float) ($incomeStatement['total_cogs'] ?? 0);
        $totalExpenses = (float) ($incomeStatement['total_expenses'] ?? 0);
        $shuBeforeTax = (float) ($incomeStatement['income_before_tax'] ?? ($totalRevenue - $totalCOGS - $totalExpenses));
        $taxIsBooked = ($incomeStatement['tax_source'] ?? null) === 'booked';

        if ($shuBeforeTax > 0 && ! $taxIsBooked) {
            throw new \Exception("Beban pajak (akun 5210) tahun {$periodYear} belum dijurnal dan diposting. Catat dan posting jurnal pajak (Debit Beban Pajak, Kredit Utang Pajak) terlebih dahulu, lalu hitung SHU.");
        }

        $taxAmount = $taxIsBooked ? (float) ($incomeStatement['tax'] ?? 0) : 0.0;
        $netIncome = $shuBeforeTax - $taxAmount;

        // Rugi tahun-tahun sebelumnya yang belum tertutup dikurangkan dari laba tahun ini sebelum dibagikan.
        $priorLossOffset = $netIncome > 0
            ? min($netIncome, $this->financialReportService->getAccumulatedLossUntil($cooperativeId, $startDate->copy()->subDay()))
            : 0.0;
        $shuAmount = $netIncome - $priorLossOffset;

        return compact('totalRevenue', 'totalCOGS', 'totalExpenses', 'shuBeforeTax', 'taxAmount', 'shuAmount', 'priorLossOffset');
    }

    /**
     * Get active allocation setting untuk koperasi
     */
    public function getActiveAllocationSetting(int $cooperativeId): ?ShuAllocationSetting
    {
        return ShuAllocationSetting::where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Simpan breakdown alokasi SHU ke tabel shu_period_allocations.
     */
    protected function syncPeriodAllocations(ShuPeriod $period, ?ShuAllocationSetting $allocationSetting = null): void
    {
        if (! $allocationSetting) {
            Log::warning("ShuCalculationService: Tidak ada pengaturan alokasi aktif untuk koperasi {$period->cooperative_id}.");
            $period->allocations()->delete();

            return;
        }

        $items = $allocationSetting->items()
            ->where('is_active', true)
            ->with('allocationType')
            ->orderBy('order')
            ->get();

        if ($items->isEmpty()) {
            Log::warning("ShuCalculationService: Pengaturan alokasi koperasi {$period->cooperative_id} belum memiliki item aktif.");
            $period->allocations()->delete();

            return;
        }

        $period->allocations()->delete();

        $candidateRows = [];

        foreach ($items as $item) {
            $allocationType = $item->allocationType;

            if (! $allocationType) {
                continue;
            }

            if (
                $allocationType->chart_of_account_id
                && ! ChartOfAccount::query()
                    ->forCooperative($period->cooperative_id)
                    ->whereKey($allocationType->chart_of_account_id)
                    ->exists()
            ) {
                Log::warning("ShuCalculationService: Tipe alokasi '{$allocationType->code}' memakai COA ID {$allocationType->chart_of_account_id} yang tidak tersedia untuk koperasi {$period->cooperative_id}; baris dilewati.");

                continue;
            }

            $candidateRows[] = [
                'shu_allocation_type_id' => $allocationType->id,
                'chart_of_account_id' => $allocationType->chart_of_account_id,
                'allocation_name' => $allocationType->name,
                'allocation_code' => $allocationType->code,
                'allocation_type' => $allocationType->allocation_type ?? 'wajib',
                'percentage' => (float) $item->percentage,
                'is_active' => true,
                'order' => $item->order ?? 0,
            ];
        }

        $rows = ShuAllocationCalculator::allocateByPercentage((float) $period->shu_amount, $candidateRows);

        if ($rows === []) {
            return;
        }

        $period->allocations()->createMany($rows);
    }
}
