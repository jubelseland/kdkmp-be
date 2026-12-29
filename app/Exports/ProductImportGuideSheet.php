<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lembar "Petunjuk" templat impor produk: langkah pengisian lalu penjelasan setiap kolom. */
class ProductImportGuideSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    private const STEPS = [
        'Cara mengisi',
        '1. Isi lembar "Produk" dulu, satu baris untuk satu produk. Baris yang sudah ada hanya contoh: hapus sebelum mengisi data Anda.',
        '2. Produk yang juga dijual per pack atau dus: tambahkan satuannya di lembar "Satuan Lain". Produk satu satuan tidak perlu diisi di sana.',
        '3. Produk yang lebih murah bila dibeli banyak: tambahkan harganya di lembar "Harga Grosir".',
        '4. Lembar "Satuan Lain" dan "Harga Grosir" dihubungkan ke produk lewat Barcode Produk. Keduanya boleh dikosongkan.',
        '5. Judul kolom merah bertanda * wajib diisi, abu-abu boleh kosong. Jangan mengubah judul kolom atau nama lembar.',
        '6. Unggah berkasnya, lalu tekan Periksa Berkas. Baris yang salah ditampilkan sebelum ada data yang disimpan.',
        'Hal yang perlu diketahui',
        '- Produk yang barcode atau SKU-nya sudah ada di koperasi dilewati, tidak ditimpa.',
        '- Bila satuan atau harga grosirnya salah, produknya ikut ditahan supaya tidak tersimpan setengah.',
        '- Harga ditulis angka biasa tanpa "Rp" dan tidak boleh negatif. Harga anggota tidak boleh lebih besar dari harga jual.',
        '- Stok Awal menjadi persediaan seharga Harga Beli dan tidak dijurnal sebagai pembelian; bendahara mencatat nilainya lewat Input Saldo Awal.',
        '- Barang titipan tidak diimpor dari sini. Daftarkan di menu Produk, bagian Barang Titipan.',
        '- Gambar produk diunggah dari formulir Produk setelah impor selesai.',
    ];

    private const COLUMNS = [
        ['Produk', 'SKU', 'Tidak', 'SKU-001', 'Dibuat otomatis bila kosong. Tidak boleh kembar.'],
        ['Produk', 'Barcode *', 'Ya', '8999999000011', 'Tidak boleh kembar. Dipakai juga di dua lembar lainnya.'],
        ['Produk', 'Nama *', 'Ya', 'Mie Instan Goreng', 'Paling panjang 200 huruf.'],
        ['Produk', 'Kategori', 'Tidak', 'Makanan, Mie', 'Lebih dari satu dipisah koma. Kategori yang belum ada dibuat otomatis.'],
        ['Produk', 'Satuan Dasar', 'Tidak', 'pcs', 'Satuan terkecil yang dijual. Kosong dibaca pcs. Contoh lain: botol, bungkus, pack, kaleng, sachet, kg, liter.'],
        ['Produk', 'Harga Beli *', 'Ya', '2400', 'Harga beli per satuan dasar.'],
        ['Produk', 'Harga Jual *', 'Ya', '3000', 'Harga jual per satuan dasar.'],
        ['Produk', 'Harga Anggota', 'Tidak', '2900', 'Kosong berarti sama dengan harga jual.'],
        ['Produk', 'Stok Awal', 'Tidak', '120', 'Dihitung dalam satuan dasar, bilangan bulat. Kosong dibaca 0.'],
        ['Produk', 'Berat (kg)', 'Tidak', '0,09', 'Dipakai untuk pengiriman.'],
        ['Produk', 'Tanggal Kedaluwarsa', 'Tidak', '2027-10-31', 'Tulis tahun-bulan-tanggal, atau tanggal/bulan/tahun.'],
        ['Produk', 'Deskripsi', 'Tidak', 'Mie goreng rasa original', 'Keterangan yang dilihat pembeli.'],
        ['Produk', 'Perlu Resep', 'Tidak', 'Tidak', 'Ya atau Tidak. Ya hanya untuk toko apotek. Kosong dibaca Tidak.'],
        ['Produk', 'Produk Unggulan', 'Tidak', 'Ya', 'Ya atau Tidak. Kosong dibaca Tidak.'],
        ['Produk', 'Status', 'Tidak', 'Aktif', 'Aktif atau Nonaktif. Kosong dibaca Aktif.'],
        ['Produk', 'Kode Produk Nasional', 'Tidak', '', 'Kode SIMKOPDES. Kosongkan bila tidak tahu.'],
        ['Satuan Lain', 'Barcode Produk *', 'Ya', '8999999000011', 'Barcode yang sama dengan di lembar Produk.'],
        ['Satuan Lain', 'Nama Satuan *', 'Ya', 'Dus (40 pcs)', 'Nama yang tampil di kasir. Satuan dasar tidak perlu ditulis lagi.'],
        ['Satuan Lain', 'Kode Satuan', 'Tidak', 'dus', 'Kosong berarti memakai kata pertama Nama Satuan.'],
        ['Satuan Lain', 'Isi *', 'Ya', '40', 'Berapa satuan dasar di dalamnya. 1 dus = 40 pcs, jadi diisi 40.'],
        ['Satuan Lain', 'Harga Jual *', 'Ya', '112000', 'Harga satu satuan ini, bukan harga per satuan dasar.'],
        ['Satuan Lain', 'Harga Anggota', 'Tidak', '110000', 'Kosong berarti sama dengan harga jual satuan ini.'],
        ['Harga Grosir', 'Barcode Produk *', 'Ya', '8999999000011', 'Barcode yang sama dengan di lembar Produk.'],
        ['Harga Grosir', 'Satuan', 'Tidak', 'Dus (40 pcs)', 'Kosong berarti satuan dasar. Selain itu tulis Nama Satuan dari lembar Satuan Lain.'],
        ['Harga Grosir', 'Beli Minimal *', 'Ya', '5', 'Jumlah paling sedikit supaya harga ini berlaku.'],
        ['Harga Grosir', 'Harga *', 'Ya', '110000', 'Harga per satuan setelah jumlahnya tercapai.'],
        ['Harga Grosir', 'Harga Anggota', 'Tidak', '108000', 'Kosong berarti anggota membayar harga grosir yang sama.'],
    ];

    public function title(): string
    {
        return 'Petunjuk';
    }

    public function array(): array
    {
        return [
            ...array_map(fn (string $line): array => [$line], self::STEPS),
            [''],
            ['Lembar', 'Kolom', 'Wajib?', 'Contoh', 'Catatan'],
            ...self::COLUMNS,
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 16, 'B' => 24, 'C' => 10, 'D' => 26, 'E' => 95];
    }

    public function styles(Worksheet $sheet): array
    {
        $header = count(self::STEPS) + 2;

        foreach (self::STEPS as $index => $line) {
            $sheet->mergeCells('A'.($index + 1).':E'.($index + 1));
            $sheet->getStyle('A'.($index + 1))->getFont()->setBold(! preg_match('/^(\d+\.|-) /', $line));
        }

        $sheet->getStyle("A{$header}:E{$header}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
        ]);
        $sheet->getStyle('A'.($header + 1).':E'.($header + count(self::COLUMNS)))->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP)
            ->setWrapText(true);

        return [];
    }
}
