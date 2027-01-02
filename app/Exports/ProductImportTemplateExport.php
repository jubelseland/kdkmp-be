<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Templat impor produk: lembar "Produk", "Satuan Lain" (multi satuan), "Harga Grosir", dan "Petunjuk".
 * Satu barang contohnya bisa diimpor apa adanya, jadi pengurus melihat hasil yang utuh.
 */
class ProductImportTemplateExport implements Export, WithMultipleSheets
{
    public const SHEET_PRODUCTS = 'Produk';

    public const SHEET_UNITS = 'Satuan Lain';

    public const SHEET_TIERS = 'Harga Grosir';

    public const HEADINGS = [
        'SKU', 'Barcode *', 'Nama *', 'Kategori', 'Satuan Dasar', 'Harga Beli *', 'Harga Jual *', 'Harga Anggota', 'Stok Awal',
        'Berat (kg)', 'Tanggal Kedaluwarsa', 'Deskripsi', 'Perlu Resep', 'Produk Unggulan', 'Status', 'Kode Produk Nasional',
    ];

    public const UNIT_HEADINGS = ['Barcode Produk *', 'Nama Satuan *', 'Kode Satuan', 'Isi *', 'Harga Jual *', 'Harga Anggota'];

    public const TIER_HEADINGS = ['Barcode Produk *', 'Satuan', 'Beli Minimal *', 'Harga *', 'Harga Anggota'];

    public function sheets(): array
    {
        $expiry = now()->addMonthsNoOverflow(10)->format('Y-m-d');

        return [
            new ProductImportTemplateSheet(self::SHEET_PRODUCTS, self::HEADINGS, [
                ['SKU-001', '8999999000011', 'Mie Instan Goreng', 'Makanan, Mie', 'pcs', 2400, 3000, 2900, 120, 0.09, $expiry, 'Mie goreng rasa original', 'Tidak', 'Ya', 'Aktif', null],
            ], ['SKU', 'Barcode *', 'Kode Produk Nasional'], [
                'Perlu Resep' => ['Ya', 'Tidak'],
                'Produk Unggulan' => ['Ya', 'Tidak'],
                'Status' => ['Aktif', 'Nonaktif'],
            ]),
            new ProductImportTemplateSheet(self::SHEET_UNITS, self::UNIT_HEADINGS, [
                ['8999999000011', 'Dus (40 pcs)', 'dus', 40, 112000, 110000],
            ], ['Barcode Produk *']),
            new ProductImportTemplateSheet(self::SHEET_TIERS, self::TIER_HEADINGS, [
                ['8999999000011', 'Dus (40 pcs)', 5, 110000, 108000],
            ], ['Barcode Produk *']),
            new ProductImportGuideSheet,
        ];
    }
}
