<?php

namespace App\Helpers;

class Money
{
    /**
     * Round amount to whole rupiah (IDR without cents).
     */
    public static function roundRupiah(float|int|string|null $amount): int
    {
        return (int) round((float) $amount);
    }

    /**
     * Format amount for BTN SNAP API (IDR, 2 decimals, always .00).
     */
    public static function formatBtnAmount(float|int|string|null $amount): string
    {
        return number_format(self::roundRupiah($amount), 2, '.', '');
    }
}
