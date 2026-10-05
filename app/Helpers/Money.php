<?php

namespace App\Helpers;

class Money
{
    public static function toMinorUnits(float|int|string|null $amount): ?int
    {
        if (is_float($amount)) {
            $amount = number_format($amount, 2, '.', '');
        }

        $value = trim((string) $amount);
        if (! preg_match('/^(0|[1-9]\d*)(?:\.(\d{1,2}))?$/', $value, $matches)) {
            return null;
        }

        $fraction = str_pad($matches[2] ?? '', 2, '0');

        return ((int) $matches[1] * 100) + (int) $fraction;
    }

    public static function amountsMatch(
        float|int|string|null $expected,
        float|int|string|null $actual,
    ): bool {
        $expectedMinor = self::toMinorUnits($expected);
        $actualMinor = self::toMinorUnits($actual);

        return $expectedMinor !== null && $expectedMinor === $actualMinor;
    }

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
        $minorUnits = self::toMinorUnits($amount);

        if ($minorUnits === null) {
            throw new \InvalidArgumentException('Nominal pembayaran tidak valid.');
        }

        return number_format($minorUnits / 100, 2, '.', '');
    }
}
