<?php

use App\Support\CurrencyInputHelper;

it('mengurai format rupiah indonesia tanpa desimal', function (): void {
    expect(CurrencyInputHelper::parseRupiah('100.000'))->toBe(100000.0)
        ->and(CurrencyInputHelper::parseRupiah('10.000'))->toBe(10000.0)
        ->and(CurrencyInputHelper::parseRupiah(50000))->toBe(50000.0);
});

it('mengurai format rupiah dengan desimal', function (): void {
    expect(CurrencyInputHelper::parseRupiah('1.250.000,50'))->toBe(1250000.5);
});

it('mengembalikan nol untuk nilai kosong', function (): void {
    expect(CurrencyInputHelper::parseRupiah(null))->toBe(0.0)
        ->and(CurrencyInputHelper::parseRupiah(''))->toBe(0.0);
});

it('memformat persen tanpa pembulatan ke bilangan bulat', function (): void {
    expect(CurrencyInputHelper::formatPercent(1.6))->toBe('1,6')
        ->and(CurrencyInputHelper::formatPercent(5.5))->toBe('5,5')
        ->and(CurrencyInputHelper::formatPercent(2.5))->toBe('2,5')
        ->and(CurrencyInputHelper::formatPercent(2))->toBe('2');
});

it('memformat rupiah dengan pemisah ribuan', function (): void {
    expect(CurrencyInputHelper::formatRupiah(548000))->toBe('548.000');
});
