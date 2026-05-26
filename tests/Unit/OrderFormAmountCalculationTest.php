<?php

use App\Support\CurrencyInputHelper;

it('menghitung subtotal item pesanan dari format mask rupiah', function (): void {
    $items = [
        ['quantity' => 2, 'unit_price' => '50.000'],
        ['quantity' => 1, 'unit_price' => '25.000'],
    ];

    $subtotal = collect($items)->sum(function (array $item): float {
        $qty = (int) ($item['quantity'] ?? 0);
        $price = CurrencyInputHelper::parseRupiah($item['unit_price'] ?? 0);

        return $qty * $price;
    });

    expect($subtotal)->toBe(125000.0);
});

it('menghitung total pesanan termasuk ongkir biaya dan diskon', function (): void {
    $subtotal = 100000.0;
    $delivery = CurrencyInputHelper::parseRupiah('15.000');
    $admin = CurrencyInputHelper::parseRupiah('2.500');
    $discount = CurrencyInputHelper::parseRupiah('5.000');

    $total = max(0, $subtotal + $delivery + $admin - $discount);

    expect($total)->toBe(112500.0);
});
