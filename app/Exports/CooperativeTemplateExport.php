<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CooperativeTemplateExport implements FromArray, WithColumnWidths, WithHeadings, WithStyles
{
    public function array(): array
    {
        return [
            [
                'Koperasi Serba Usaha Sejahtera',
                "'3201234567890123",
                '1234/BH/2024',
                'Kosambi',
                'Jl. Raya Kosambi No. 123, Tangerang',
                "'02112345678",
                'info@koperasi.com',
                '2024-01-15',
            ],
            [
                'Koperasi Maju Bersama',
                "'3201234567890456",
                '5678/BH/2024',
                '3201232001', // contoh kode desa
                'Jl. Sudirman No. 10, Bandung',
                "'081234567890",
                'kontak@koperasi.id',
                '2023-12-01',
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'nama_koperasi',
            'nik',
            'nomor_badan_hukum',
            'desa_kelurahan', // Nama atau Kode
            'alamat',
            'no_telepon',
            'email',
            'tanggal_berdiri', // YYYY-MM-DD
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 35,
            'B' => 20,
            'C' => 22,
            'D' => 25,
            'E' => 40,
            'F' => 18,
            'G' => 30,
            'H' => 18,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(25);

        for ($row = 2; $row <= 3; $row++) {
            $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $fillColor],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E5E7EB'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
        }

        // NIK & No telepon sebagai teks agar tidak berubah format
        $sheet->getStyle('B:B')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('F:F')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        return [];
    }
}
