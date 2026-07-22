<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Konsumsi lapisan stok (FIFO/LIFO) dan hitung weighted unit cost — tanpa Eloquent.
 */
final class FifoLayerCostCalculator
{
    /**
     * @param  list<array{quantity_remaining: int|float, unit_cost: float|int|string}>  $layers
     * @return array{
     *     total_cost: float,
     *     weighted_unit_cost: float,
     *     consumptions: list<array{index: int, take: int, quantity_remaining: int}>
     * }
     */
    public static function consume(array $layers, int $quantity): array
    {
        if ($quantity <= 0) {
            return [
                'total_cost' => 0.0,
                'weighted_unit_cost' => 0.0,
                'consumptions' => [],
            ];
        }

        $remaining = $quantity;
        $totalCost = 0.0;
        $consumptions = [];

        foreach ($layers as $index => $layer) {
            if ($remaining <= 0) {
                break;
            }

            $layerQty = (int) ($layer['quantity_remaining'] ?? 0);
            if ($layerQty <= 0) {
                continue;
            }

            $take = min($remaining, $layerQty);
            $totalCost += $take * (float) ($layer['unit_cost'] ?? 0);
            $consumptions[] = [
                'index' => (int) $index,
                'take' => $take,
                'quantity_remaining' => $layerQty - $take,
            ];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new InvalidArgumentException(
                "Lapisan stok tidak cukup: butuh {$quantity} unit, kurang {$remaining}."
            );
        }

        return [
            'total_cost' => round($totalCost, 2),
            'weighted_unit_cost' => round($totalCost / max(1, $quantity), 4),
            'consumptions' => $consumptions,
        ];
    }
}
