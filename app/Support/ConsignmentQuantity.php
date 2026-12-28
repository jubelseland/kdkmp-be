<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;

/**
 * Jumlah barang titipan. Barang timbangan disimpan dalam gram tetapi diketik, ditampilkan, dan dihargai per kilogram.
 */
final class ConsignmentQuantity
{
    public const GRAMS_PER_KG = 1000;

    /** Jumlah terbesar yang masuk akal untuk satu isian, dalam satuan harga. */
    public const MAX_PRICE_UNITS = 100_000;

    /** Isi satu satuan harga dalam satuan dasar: 1000 gram untuk timbangan, selain itu 1. */
    public static function basePerPriceUnit(Product $product): int
    {
        return $product->is_weighed ? self::GRAMS_PER_KG : 1;
    }

    /** Jumlah satuan dasar menjadi satuan harga (kg atau buah). */
    public static function toPriceUnits(Product $product, int $quantity): float
    {
        return $quantity / self::basePerPriceUnit($product);
    }

    /**
     * Angka dari formulir menjadi satuan dasar. "1,25" kg menjadi 1250 gram dan "1.000" buah menjadi 1000. Null bila
     * bukan angka yang sah, misalnya pecahan untuk barang yang dijual per buah atau lebih halus dari satu gram.
     */
    public static function fromInput(Product $product, mixed $input): ?int
    {
        return self::parse((bool) $product->is_weighed, $input);
    }

    /** Sama dengan `fromInput()`, untuk formulir yang hanya menyimpan penanda timbangannya. */
    public static function parse(bool $isWeighed, mixed $input): ?int
    {
        if (is_string($input)) {
            $input = self::normalize($isWeighed, trim($input));
        }

        if (! is_int($input) && ! is_float($input)) {
            return null;
        }

        $quantity = (float) $input * ($isWeighed ? self::GRAMS_PER_KG : 1);

        return $quantity >= 0 && abs($quantity - round($quantity)) < 0.0001 ? (int) round($quantity) : null;
    }

    /** Titik adalah tanda ribuan pada jumlah buah; pada berat, titik tanpa koma dibaca sebagai desimal. */
    private static function normalize(bool $isWeighed, string $text): ?float
    {
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $text) && ! $isWeighed) {
            $text = str_replace('.', '', $text);
        } elseif ($isWeighed) {
            $text = str_contains($text, ',')
                ? str_replace(',', '.', preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $text) ? str_replace('.', '', $text) : $text)
                : $text;
        }

        return preg_match($isWeighed ? '/^\d{1,9}(\.\d+)?$/' : '/^\d{1,9}$/', $text) ? (float) $text : null;
    }

    /** Untuk ditampilkan: "30 bungkus" atau "1,25 kg". */
    public static function format(Product $product, int $quantity): string
    {
        return self::number($product, $quantity).' '.self::unitLabel($product);
    }

    /** Angkanya saja: "30" atau "1,25". */
    public static function number(Product $product, int $quantity): string
    {
        if (! $product->is_weighed) {
            return number_format($quantity, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($quantity / self::GRAMS_PER_KG, 3, ',', '.'), '0'), ',');
    }

    public static function unitLabel(Product $product): string
    {
        return $product->is_weighed ? 'kg' : ((string) $product->unit !== '' ? (string) $product->unit : 'pcs');
    }
}
