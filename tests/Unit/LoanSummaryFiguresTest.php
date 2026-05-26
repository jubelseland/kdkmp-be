<?php

use App\Support\CurrencyInputHelper;

it('menghitung ringkasan pinjaman sesuai aturan bisnis', function (): void {
    $principal = 500_000;
    $rate = 1.6;
    $months = 12;
    $adminFee = 10_000;
    $provisionFee = 12_500; // 2.5%
    $otherFee = 7_500; // 1.5%

    $totalInterest = $principal * ($rate / 100) * $months;
    $totalLoanAmount = $principal + $totalInterest;
    $monthlyInstallment = $totalLoanAmount / $months;
    $amountReceived = $principal - ($adminFee + $provisionFee + $otherFee);

    expect((int) round($totalLoanAmount))->toBe(596_000)
        ->and((int) round($monthlyInstallment))->toBe(49_667)
        ->and((int) round($amountReceived))->toBe(470_000)
        ->and(CurrencyInputHelper::formatRupiah($amountReceived))->toBe('470.000')
        ->and(CurrencyInputHelper::formatPercent($rate))->toBe('1,6');
});
