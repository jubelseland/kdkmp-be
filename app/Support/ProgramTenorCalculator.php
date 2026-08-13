<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class ProgramTenorCalculator
{
    /**
     * Hitung preview tenor yang selaras dengan pembuatan rekening + jadwal tagihan.
     *
     * @return array{
     *     target_amount: float,
     *     tenor_months: int,
     *     monthly_deposit: float,
     *     last_installment: float,
     *     start_date: string,
     *     end_date: string,
     *     total_obligations: int,
     *     first_due_date: string,
     *     last_due_date: string
     * }
     */
    public static function preview(float $targetAmount, int $tenorMonths, string $startDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = $start->copy()->addMonths($tenorMonths);
        $monthlyDeposit = (float) ceil($targetAmount / $tenorMonths);
        $remainder = $targetAmount - ($monthlyDeposit * $tenorMonths);
        $lastInstallment = $monthlyDeposit + $remainder;

        $firstDue = $start->copy()->startOfMonth()->addMonth();
        $lastDue = $start->copy()->addMonths($tenorMonths - 1)->startOfMonth()->addMonth();

        return [
            'target_amount' => $targetAmount,
            'tenor_months' => $tenorMonths,
            'monthly_deposit' => $monthlyDeposit,
            'last_installment' => $lastInstallment,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'total_obligations' => $tenorMonths,
            'first_due_date' => $firstDue->format('Y-m-d'),
            'last_due_date' => $lastDue->format('Y-m-d'),
        ];
    }

    /**
     * @return list<array{
     *     installment_number: int,
     *     period_year: int,
     *     period_month: int,
     *     obligated_amount: float,
     *     due_date: string
     * }>
     */
    public static function buildObligationSchedule(float $targetAmount, int $tenorMonths, string $startDate): array
    {
        $preview = self::preview($targetAmount, $tenorMonths, $startDate);
        $start = Carbon::parse($preview['start_date'])->startOfDay();
        $schedule = [];

        for ($i = 0; $i < $tenorMonths; $i++) {
            $periodDate = $start->copy()->addMonths($i);
            $dueDate = $periodDate->copy()->startOfMonth()->addMonth();
            $obligatedAmount = $preview['monthly_deposit'];

            if ($i === $tenorMonths - 1) {
                $obligatedAmount = $preview['last_installment'];
            }

            $schedule[] = [
                'installment_number' => $i + 1,
                'period_year' => $periodDate->year,
                'period_month' => $periodDate->month,
                'obligated_amount' => $obligatedAmount,
                'due_date' => $dueDate->format('Y-m-d'),
            ];
        }

        return $schedule;
    }
}
