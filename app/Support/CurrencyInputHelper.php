<?php

namespace App\Support;

class CurrencyInputHelper
{
    /**
     * Ubah nilai input mask Rupiah (format ID) menjadi float.
     */
    public static function parseRupiah(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $string = (string) $value;
        $string = preg_replace('/[^\d.,]/', '', $string) ?? '';

        if ($string === '') {
            return 0.0;
        }

        if (str_contains($string, ',')) {
            $string = str_replace('.', '', $string);
            $string = str_replace(',', '.', $string);
        } else {
            $string = str_replace('.', '', $string);
        }

        return (float) $string;
    }

    /**
     * Format angka persen untuk tampilan (format Indonesia, tanpa nol desimal berlebih).
     */
    public static function formatPercent(float|int|string|null $value, int $maxDecimals = 2): string
    {
        $formatted = number_format((float) $value, $maxDecimals, ',', '.');

        if (! str_contains($formatted, ',')) {
            return $formatted;
        }

        return rtrim(rtrim($formatted, '0'), ',');
    }

    public static function formatRupiah(float|int|string|null $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }
}
