<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Templat impor produk dan stok awal: sheet "Produk" (isi) dan "Petunjuk".
 */
class ProductImportTemplateExport implements Export, WithMultipleSheets
{
    public const HEADINGS = ['SKU', 'Barcode', 'Nama', 'Kategori', 'Satuan Dasar', 'Harga Beli', 'Harga Jual', 'Harga Anggota', 'Stok Awal'];

    public function sheets(): array
    {
        return [
            new class implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithTitle
            {
                public function array(): array
                {
                    return [
                        ['SKU-001', '8999999000011', 'Mie Instan Goreng', 'Makanan', 'pcs', 2000, 3000, 2800, 120],
                        ['', '8999999000028', 'Beras Premium 5 kg', 'Sembako', 'karung', 58000, 65000, '', 20],
                    ];
                }

                public function headings(): array
                {
                    return ProductImportTemplateExport::HEADINGS;
                }

                public function columnFormats(): array
                {
                    return ['A' => NumberFormat::FORMAT_TEXT, 'B' => NumberFormat::FORMAT_TEXT];
                }

                public function title(): string
                {
                    return 'Produk';
                }
            },
            new class implements FromArray, ShouldAutoSize, WithTitle
            {
                public function array(): array
                {
                    return [
                        ['Petunjuk pengisian'],
                        ['1. Isi sheet "Produk" mulai baris 2. Jangan mengubah judul kolom.'],
                        ['2. Wajib diisi: Barcode, Nama, Harga Beli, Harga Jual. SKU, Kategori, Harga Anggota, dan Stok Awal boleh kosong.'],
                        ['3. Satuan Dasar kosong dibaca "pcs". Stok Awal harus bilangan bulat (tanpa desimal), kosong dibaca 0.'],
                        ['4. Harga ditulis angka biasa tanpa "Rp". Harga tidak boleh negatif.'],
                        ['5. SKU dan Barcode tidak boleh kembar di dalam berkas.'],
                        ['6. Produk yang barcode atau SKU-nya sudah ada di toko dilewati dan tidak ditimpa.'],
                        ['7. Kategori yang belum ada dibuat otomatis.'],
                        ['8. Stok Awal membentuk persediaan berharga Harga Beli dan tidak dijurnal sebagai pembelian; nilainya dicatat bendahara lewat saldo awal.'],
                        ['9. Anda akan melihat pratinjau dan baris yang salah sebelum data disimpan.'],
                    ];
                }

                public function title(): string
                {
                    return 'Petunjuk';
                }
            },
        ];
    }
}
