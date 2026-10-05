<?php

use App\Helpers\Money;

it('menormalisasi nominal IDR ke minor units secara eksak', function (string|int $amount, int $expected): void {
    expect(Money::toMinorUnits($amount))->toBe($expected);
})->with([
    ['50000', 5_000_000],
    ['50000.00', 5_000_000],
    ['50000.50', 5_000_050],
    [50000, 5_000_000],
]);

it('menolak format nominal yang ambigu atau tidak valid', function (mixed $amount): void {
    expect(Money::toMinorUnits($amount))->toBeNull();
})->with([
    'negative' => '-1.00',
    'three decimals' => '1.001',
    'thousands separator' => '50,000.00',
    'scientific notation' => '5e4',
    'empty' => '',
]);

it('membandingkan nominal tanpa toleransi', function (): void {
    expect(Money::amountsMatch('50000.00', '50000.00'))->toBeTrue()
        ->and(Money::amountsMatch('50000.00', '50000.01'))->toBeFalse();
});
