<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Alokasi SHU berbasis persentase + koreksi selisih pembulatan.
 */
final class ShuAllocationCalculator
{
    /**
     * @param  list<array<string, mixed>>  $items  tiap item wajib punya key `percentage`
     * @return list<array<string, mixed>>
     */
    public static function allocateByPercentage(float $totalShu, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $allocatedTotal = 0.0;
        $rows = [];

        foreach ($items as $item) {
            $percentage = (float) ($item['percentage'] ?? 0);
            $amount = round($totalShu * ($percentage / 100), 2);
            $allocatedTotal += $amount;

            $rows[] = array_merge($item, [
                'percentage' => $percentage,
                'amount' => $amount,
            ]);
        }

        $difference = round($totalShu - $allocatedTotal, 2);
        if (abs($difference) > 0) {
            $lastIndex = count($rows) - 1;
            $rows[$lastIndex]['amount'] = round(((float) $rows[$lastIndex]['amount']) + $difference, 2);
        }

        return $rows;
    }

    public static function percentageOf(float $total, float $percentage): float
    {
        return $total * ($percentage / 100);
    }

    public static function proportionalAmount(float $totalAmount, float $share, float $totalShares): float
    {
        if ($totalShares <= 0) {
            return 0.0;
        }

        return $totalAmount * ($share / $totalShares);
    }
}
