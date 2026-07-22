<?php

use App\Support\ShuAllocationCalculator;

it('mengalokasikan SHU berdasarkan persentase dan mengoreksi selisih pembulatan', function (): void {
    $rows = ShuAllocationCalculator::allocateByPercentage(100.01, [
        ['code' => 'a', 'percentage' => 33.33],
        ['code' => 'b', 'percentage' => 33.33],
        ['code' => 'c', 'percentage' => 33.34],
    ]);

    expect($rows)->toHaveCount(3)
        ->and($rows[0]['amount'])->toBe(33.33)
        ->and($rows[1]['amount'])->toBe(33.33)
        ->and($rows[2]['amount'])->toBe(33.35)
        ->and(round(array_sum(array_column($rows, 'amount')), 2))->toBe(100.01);
});

it('menghitung proporsi share terhadap total', function (): void {
    expect(ShuAllocationCalculator::proportionalAmount(10_000, 250, 1000))->toBe(2500.0)
        ->and(ShuAllocationCalculator::proportionalAmount(10_000, 100, 0))->toBe(0.0)
        ->and(ShuAllocationCalculator::percentageOf(200_000, 40))->toBe(80000.0);
});
