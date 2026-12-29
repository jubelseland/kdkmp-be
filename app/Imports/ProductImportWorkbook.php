<?php

declare(strict_types=1);

namespace App\Imports;

use App\Exports\ProductImportTemplateExport;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use RuntimeException;

/**
 * Lembar yang dibaca dari berkas impor produk. Lembar dicari menurut namanya, jadi urutannya boleh berubah. Berkas
 * lama dan hasil ekspor yang hanya punya satu lembar tetap dibaca: lembar pertamanya dianggap lembar Produk.
 */
class ProductImportWorkbook implements Import, WithMultipleSheets
{
    /** @var array<string, int> Nama lembar templat => urutannya di berkas. */
    private array $positions = [];

    /** @param  list<string>  $sheetNames  Nama lembar di berkas, sesuai urutannya. */
    public function __construct(array $sheetNames)
    {
        $names = array_map(fn (string $name): string => mb_strtolower(trim($name)), $sheetNames);

        foreach ([ProductImportTemplateExport::SHEET_PRODUCTS, ProductImportTemplateExport::SHEET_UNITS, ProductImportTemplateExport::SHEET_TIERS] as $title) {
            $position = array_search(mb_strtolower($title), $names, true);

            if ($position !== false) {
                $this->positions[$title] = $position;
            }
        }

        if ($this->positions !== [] && ! isset($this->positions[ProductImportTemplateExport::SHEET_PRODUCTS])) {
            throw new RuntimeException('Lembar "Produk" tidak ada di berkas. Pakai nama lembar yang sama dengan templat.');
        }

        $this->positions[ProductImportTemplateExport::SHEET_PRODUCTS] ??= 0;
    }

    public function sheets(): array
    {
        return array_fill_keys($this->positions, new ProductImportSheet);
    }

    public function position(string $title): ?int
    {
        return $this->positions[$title] ?? null;
    }
}
