<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ConsignmentScheme;

/**
 * Rumus hak penitip dan pembagian diskon transaksi untuk barang titipan. Fungsi murni, tanpa database;
 * kasir offline memakai rumus yang sama (public/js/pos-offline-math.js).
 */
final class ConsignmentPricing
{
    /**
     * Hak penitip untuk sejumlah barang, dibulatkan ke rupiah. Sisa pembulatan menjadi bagian koperasi.
     *
     * @param  float  $value  Harga dasar, komisi persen, atau komisi rupiah, sesuai skema.
     * @param  float  $normalAmount  Harga jual normal seluruh barang itu, sebelum harga anggota, harga bertingkat, dan diskon.
     * @param  float  $priceUnits  Jumlah dalam satuan harga: buah/bungkus, atau kilogram untuk barang timbangan.
     */
    public static function payable(ConsignmentScheme $scheme, float $value, float $normalAmount, float $priceUnits): float
    {
        return max(0.0, round(self::exactPayable($scheme, $value, $normalAmount, $priceUnits)));
    }

    /** Harga satu penimbangan: harga per kg × berat, dibulatkan ke rupiah. */
    public static function weighedPrice(float $pricePerKg, int $grams): float
    {
        return round($pricePerKg * $grams / ConsignmentQuantity::GRAMS_PER_KG);
    }

    /** Hak penitip sebelum dibulatkan, untuk memeriksa apakah sebuah harga jual masih menutup hak itu. */
    public static function exactPayable(ConsignmentScheme $scheme, float $value, float $normalAmount, float $priceUnits): float
    {
        return match ($scheme) {
            ConsignmentScheme::Margin => $value * $priceUnits,
            ConsignmentScheme::Percent => $normalAmount * (100 - $value) / 100,
            ConsignmentScheme::Nominal => $normalAmount - $value * $priceUnits,
        };
    }

    /**
     * Bagi diskon transaksi: barang milik koperasi menanggung lebih dulu, sisanya diambil dari bagian koperasi
     * pada barang titipan. Yang tidak tertampung menjadi `excess`, karena hak penitip tidak boleh berkurang.
     *
     * @param  list<array{subtotal: float, payable: float|null}>  $lines  payable null = barang milik koperasi.
     * @return array{allocations: list<float>, excess: float} Diskon per baris; baris barang koperasi selalu 0.
     */
    public static function allocateDiscount(array $lines, float $discount): array
    {
        $remaining = self::cents($discount);
        $rooms = [];

        foreach ($lines as $index => $line) {
            if ($line['payable'] === null) {
                $remaining -= min($remaining, self::cents($line['subtotal']));
                $rooms[$index] = 0;

                continue;
            }

            $rooms[$index] = max(0, self::cents($line['subtotal']) - self::cents($line['payable']));
        }

        $totalRoom = array_sum($rooms);
        $toShare = min($remaining, $totalRoom);
        $shares = array_map(fn (int $room): int => $totalRoom > 0 ? intdiv($toShare * $room, $totalRoom) : 0, $rooms);

        // Sisa pembagian (kurang dari satu sen per baris) dititipkan ke baris yang masih punya ruang.
        $leftover = $toShare - array_sum($shares);
        foreach ($rooms as $index => $room) {
            $extra = min($leftover, $room - $shares[$index]);
            $shares[$index] += $extra;
            $leftover -= $extra;
        }

        return [
            'allocations' => array_values(array_map(fn (int $cents): float => $cents / 100, $shares)),
            'excess' => (float) (($remaining - $toShare) / 100),
        ];
    }

    /**
     * Pecah satu angka mengikuti beberapa jumlah, tanpa kehilangan sen: sisa pembulatan masuk ke bagian terakhir.
     *
     * @param  list<int>  $quantities
     * @return list<float>
     */
    public static function split(float $amount, array $quantities): array
    {
        $total = array_sum($quantities);
        $cents = self::cents($amount);
        $parts = [];
        $used = 0;

        foreach ($quantities as $position => $quantity) {
            $isLast = $position === array_key_last($quantities);
            $part = $isLast || $total === 0 ? $cents - $used : intdiv($cents * $quantity, $total);
            $used += $part;
            $parts[] = (float) ($part / 100);
        }

        return $parts;
    }

    private static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
