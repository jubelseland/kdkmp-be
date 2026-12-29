<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Templat impor produk: lembar "Produk", "Satuan Lain" (multi satuan), "Harga Grosir", dan "Petunjuk".
 * Barang contohnya bisa diimpor apa adanya, jadi pengurus melihat hasil yang utuh.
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
        $expiry = fn (int $months): string => now()->addMonthsNoOverflow($months)->format('Y-m-d');

        return [
            new ProductImportTemplateSheet(self::SHEET_PRODUCTS, self::HEADINGS, [
                ['SKU-001', '8999999000011', 'Mie Instan Goreng', 'Makanan, Mie', 'pcs', 2400, 3000, 2900, 120, 0.09, $expiry(10), 'Mie goreng rasa original', 'Tidak', 'Ya', 'Aktif', null],
                ['SKU-002', '8999999000028', 'Beras Premium 5 kg', 'Sembako', 'pack', 68000, 75000, 73000, 20, 5, null, 'Beras putih pulen kemasan 5 kg', 'Tidak', 'Ya', 'Aktif', null],
                ['SKU-003', '8999999000035', 'Air Mineral 600 ml', 'Minuman', 'botol', 2200, 3500, 3200, 96, 0.6, $expiry(18), null, 'Tidak', 'Tidak', 'Aktif', null],
                ['', '8999999000042', 'Telur Ayam', 'Sembako', 'kg', 26000, 30000, null, 30, 1, null, 'Dijual per kg atau per peti', null, null, null, null],
                ['', '8999999000059', 'Garam Halus 250 gr', null, 'bungkus', 2500, 3500, null, null, null, null, null, null, null, null, null],
                ['SKU-006', '8999999000066', 'Sirup Cocopandan', 'Minuman', 'botol', 17000, 21000, 20000, 0, 0.7, $expiry(12), 'Dijual lagi menjelang Lebaran', 'Tidak', 'Tidak', 'Nonaktif', null],
            ], ['SKU', 'Barcode *', 'Kode Produk Nasional'], [
                'Perlu Resep' => ['Ya', 'Tidak'],
                'Produk Unggulan' => ['Ya', 'Tidak'],
                'Status' => ['Aktif', 'Nonaktif'],
            ]),
            new ProductImportTemplateSheet(self::SHEET_UNITS, self::UNIT_HEADINGS, [
                ['8999999000011', 'Pack (5 pcs)', 'pack', 5, 14500, 14000],
                ['8999999000011', 'Dus (40 pcs)', 'dus', 40, 112000, 110000],
                ['8999999000035', 'Dus (24 botol)', 'dus', 24, 72000, 70000],
                ['8999999000042', 'Peti (15 kg)', 'peti', 15, 435000, null],
            ], ['Barcode Produk *']),
            new ProductImportTemplateSheet(self::SHEET_TIERS, self::TIER_HEADINGS, [
                ['8999999000011', null, 10, 2950, 2850],
                ['8999999000011', null, 20, 2900, 2800],
                ['8999999000011', 'Dus (40 pcs)', 5, 110000, 108000],
                ['8999999000028', null, 5, 74000, 72000],
                ['8999999000042', null, 5, 29500, null],
            ], ['Barcode Produk *']),
            new ProductImportGuideSheet,
        ];
    }
}
