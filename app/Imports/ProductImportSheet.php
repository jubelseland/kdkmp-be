<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Pembaca templat impor produk. Hanya membaca sheet pertama; validasi dilakukan ProductImportService.
 */
class ProductImportSheet implements ToArray, WithHeadingRow
{
    public function array(array $array): void
    {
        // Dibaca lewat Excel::toArray().
    }
}
