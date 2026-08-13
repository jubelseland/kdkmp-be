<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Kalkulasi pinjaman flat + jadwal angsuran (pokok dibulatkan ke atas).
 */
final class LoanScheduleCalculator
{
    /**
     * @return array{
     *     principal_per_month: float,
     *     remaining_principal: float,
     *     interest_per_month: float,
     *     monthly_payment: float,
     *     total_interest: float,
     *     total_payment: float
     * }
     */
    public static function totals(float $amount, int $termMonths, float $interestRatePercentage): array
    {
        $principalPerMonth = (float) ceil($amount / $termMonths);
        $remainingPrincipal = $amount - ($principalPerMonth * $termMonths);
        $interestPerMonth = ($amount * $interestRatePercentage) / 100;
        $totalInterest = $interestPerMonth * $termMonths;
        $totalPayment = ($principalPerMonth * $termMonths) + $remainingPrincipal + $totalInterest;

        return [
            'principal_per_month' => $principalPerMonth,
            'remaining_principal' => $remainingPrincipal,
            'interest_per_month' => $interestPerMonth,
            'monthly_payment' => $principalPerMonth + $interestPerMonth,
            'total_interest' => $totalInterest,
            'total_payment' => $totalPayment,
        ];
    }

    /**
     * @return list<array{
     *     installment_number: int,
     *     due_date: string,
     *     principal_amount: float,
     *     interest_amount: float,
     *     total_amount: float
     * }>
     */
    public static function buildSchedule(
        float $amount,
        int $termMonths,
        float $interestRatePercentage,
        Carbon|string|null $disbursementDate = null,
        bool $roundAmounts = true,
    ): array {
        $totals = self::totals($amount, $termMonths, $interestRatePercentage);
        $disbursement = $disbursementDate instanceof Carbon
            ? $disbursementDate->copy()
            : Carbon::parse($disbursementDate ?? now());

        $schedules = [];

        for ($i = 1; $i <= $termMonths; $i++) {
            $principal = $totals['principal_per_month'];
            if ($i === $termMonths) {
                $principal += $totals['remaining_principal'];
            }

            $interest = $totals['interest_per_month'];
            $total = $principal + $interest;

            $schedules[] = [
                'installment_number' => $i,
                'due_date' => $disbursement->copy()->addMonths($i)->format('Y-m-d'),
                'principal_amount' => $roundAmounts ? round($principal, 2) : $principal,
                'interest_amount' => $roundAmounts ? round($interest, 2) : $interest,
                'total_amount' => $roundAmounts ? round($total, 2) : $total,
            ];
        }

        return $schedules;
    }

    public static function feeAmount(float $principal, float $feeValue, string $feeType): float
    {
        return $feeType === 'percentage'
            ? ($principal * $feeValue) / 100
            : $feeValue;
    }
}
