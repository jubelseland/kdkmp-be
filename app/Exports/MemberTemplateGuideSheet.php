<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MemberTemplateGuideSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Petunjuk';
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [
            ['Isi lembar "Data Anggota". Kolom bertanda * wajib diisi. Anggota yang sudah tercatat sudah terisi; lengkapi atau biarkan apa adanya.'],
            ['Baris dicocokkan lewat NIK: NIK yang sudah ada diperbarui, NIK baru ditambahkan.'],
            [''],
            ['Kolom', 'Wajib?', 'Contoh', 'Catatan'],
            ['Nama Lengkap *', 'Ya', 'Budi Santoso', 'Nama sesuai identitas'],
            ['Jenis Kelamin *', 'Ya', 'L atau P', 'Juga diterima: Laki-laki, Perempuan'],
            ['NIK *', 'Ya', '3201234567890001', '16 digit angka'],
            ['No. Telepon *', 'Ya', '081234567890', 'Dipakai anggota untuk masuk aplikasi'],
            ['Alamat', 'Tidak', 'Jl. Merdeka No. 123', 'Kolom kosong tidak menghapus data lama'],
            ['Tanggal Bergabung', 'Tidak', '2024-01-15', 'Format YYYY-MM-DD'],
            [''],
            ['Status', '', '', 'Anggota baru menunggu persetujuan, kecuali saat unggah dipilih "Langsung aktifkan (tanpa persetujuan)".'],
            ['Kata sandi', '', '', 'Anggota membuat sandi lewat "lupa kata sandi".'],
            ['File', '', '', '.xls / .xlsx, maksimal 5 MB'],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 32,
            'B' => 10,
            'C' => 36,
            'D' => 48,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FEF3C7'],
            ],
        ]);

        $sheet->getStyle('A4:D4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->getStyle('A4:A14')->applyFromArray([
            'font' => ['bold' => true],
        ]);

        $sheet->getStyle('B4:B14')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        return [];
    }
}
