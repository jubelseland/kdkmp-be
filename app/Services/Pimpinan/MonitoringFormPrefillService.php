<?php

namespace App\Services\Pimpinan;

use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\ReportingPeriod;
use App\Services\FinancialReportService;
use Illuminate\Support\Facades\Log;
use Throwable;

class MonitoringFormPrefillService
{
    public function __construct(
        private readonly FinancialReportService $financialReports,
    ) {}

    /**
     * Nilai awal form monitoring dari data sistem (boleh diubah petugas).
     * Hanya mengisi field yang punya angka bermakna; null = biarkan kosong.
     *
     * @return array{
     *     business_volume_override: ?float,
     *     assets_override: ?float,
     *     capital_override: ?float,
     *     shu_override: ?float,
     *     members_male: ?int,
     *     members_female: ?int,
     * }
     */
    public function for(Cooperative $cooperative, ReportingPeriod $period): array
    {
        [$assets, $capital, $shu] = $this->financialMetrics($cooperative, $period);
        $memberCounts = $this->memberGenderCounts($cooperative);

        return [
            'business_volume_override' => $this->nullablePositive($this->businessVolume($cooperative, $period)),
            'assets_override' => $this->nullablePositive($assets),
            'capital_override' => $this->nullablePositive($capital),
            'shu_override' => $this->nullableFinite($shu),
            'members_male' => $memberCounts['male'] > 0 ? $memberCounts['male'] : null,
            'members_female' => $memberCounts['female'] > 0 ? $memberCounts['female'] : null,
        ];
    }

    private function businessVolume(Cooperative $cooperative, ReportingPeriod $period): float
    {
        $posRevenue = (float) PosTransaction::query()
            ->where('cooperative_id', $cooperative->id)
            ->where('status', 'completed')
            ->whereDate('transaction_date', '>=', $period->start_date)
            ->whereDate('transaction_date', '<=', $period->end_date)
            ->sum('total_amount');

        $marketplaceRevenue = (float) Order::query()
            ->where('cooperative_id', $cooperative->id)
            ->where('status', 'completed')
            ->whereDate('order_date', '>=', $period->start_date)
            ->whereDate('order_date', '<=', $period->end_date)
            ->sum('total_amount');

        return $posRevenue + $marketplaceRevenue;
    }

    /**
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    private function financialMetrics(Cooperative $cooperative, ReportingPeriod $period): array
    {
        try {
            $balanceSheet = $this->financialReports->getBalanceSheet(
                $cooperative->id,
                $period->end_date->toDateString(),
            );
            $incomeStatement = $this->financialReports->getIncomeStatement(
                $cooperative->id,
                $period->start_date->toDateString(),
                $period->end_date->toDateString(),
            );

            $assets = (float) ($balanceSheet['assets']['total_assets'] ?? 0);
            $capital = (float) ($balanceSheet['equity']['total_equity'] ?? 0);
            $shu = (float) ($incomeStatement['shu'] ?? $incomeStatement['net_income'] ?? 0);

            return [$assets, $capital, $shu];
        } catch (Throwable $exception) {
            Log::warning('MonitoringFormPrefillService: gagal membaca laporan keuangan', [
                'cooperative_id' => $cooperative->id,
                'reporting_period_id' => $period->id,
                'message' => $exception->getMessage(),
            ]);

            return [null, null, null];
        }
    }

    /**
     * @return array{male: int, female: int}
     */
    private function memberGenderCounts(Cooperative $cooperative): array
    {
        $rows = Member::query()
            ->where('cooperative_id', $cooperative->id)
            ->selectRaw("SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_count")
            ->selectRaw("SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_count")
            ->first();

        return [
            'male' => (int) ($rows?->male_count ?? 0),
            'female' => (int) ($rows?->female_count ?? 0),
        ];
    }

    private function nullablePositive(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $number = (float) $value;

        return $number > 0 ? $number : null;
    }

    private function nullableFinite(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $number = (float) $value;

        // SHU boleh negatif (rugi); 0 tanpa jurnal diabaikan.
        return $number != 0.0 ? $number : null;
    }
}
