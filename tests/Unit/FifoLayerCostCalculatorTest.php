<?php

use App\Support\FifoLayerCostCalculator;

it('mengonsumsi lapisan stok secara berurutan dan hitung weighted cost', function (): void {
    $result = FifoLayerCostCalculator::consume([
        ['quantity_remaining' => 5, 'unit_cost' => 1000],
        ['quantity_remaining' => 10, 'unit_cost' => 1200],
    ], 8);

    expect($result['total_cost'])->toBe(8600.0)
        ->and($result['weighted_unit_cost'])->toBe(1075.0)
        ->and($result['consumptions'])->toHaveCount(2)
        ->and($result['consumptions'][0])->toMatchArray([
            'index' => 0,
            'take' => 5,
            'quantity_remaining' => 0,
        ])
        ->and($result['consumptions'][1])->toMatchArray([
            'index' => 1,
            'take' => 3,
            'quantity_remaining' => 7,
        ]);
});

it('mengembalikan kosong untuk quantity non-positif', function (): void {
    expect(FifoLayerCostCalculator::consume([['quantity_remaining' => 5, 'unit_cost' => 100]], 0))
        ->toMatchArray([
            'total_cost' => 0.0,
            'weighted_unit_cost' => 0.0,
            'consumptions' => [],
        ]);
});

it('melempar exception jika stok lapisan tidak cukup', function (): void {
    FifoLayerCostCalculator::consume([
        ['quantity_remaining' => 2, 'unit_cost' => 500],
    ], 5);
})->throws(InvalidArgumentException::class);
