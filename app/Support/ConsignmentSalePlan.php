<?php

declare(strict_types=1);

namespace App\Support;

/** Hasil hitungan hak penitip untuk satu keranjang, sebelum penjualannya disimpan. */
final readonly class ConsignmentSalePlan
{
    /**
     * @param  array<int, array{payable: float, gross: float}>  $lines  Hanya baris barang titipan, menurut nomor baris keranjang.
     *                                                                  payable = hak penitip, gross = uang pembeli setelah diskon.
     * @param  string|null  $rejection  Alasan kasir harus menolak, atau null bila semua hak penitip tertutup.
     */
    public function __construct(
        public array $lines = [],
        public ?string $rejection = null,
    ) {}
}
