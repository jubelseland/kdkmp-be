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

class SavingTransactionTemplateExport implements FromArray, WithColumnWidths, WithHeadings, WithStyles
{
    public function array(): array
    {
        return [
            [
                "'2025003001",
                'sukarela',
                50000,
                'bank_transfer',
                '2026-04-21',
                'Setoran via transfer',
            ],
            [
                "'2025003002",
                'penarikan',
                10000,
                'cash',
                '2026-04-21',
                'Penarikan tunai',
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'no_rekening',
            'jenis_transaksi', // pokok|wajib|sukarela|penarikan
            'jumlah',
            'metode_pembayaran', // cash|bank_transfer|qris|ewallet|other
            'tanggal_transaksi', // YYYY-MM-DD
            'deskripsi',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18,
            'B' => 18,
            'C' => 14,
            'D' => 18,
            'E' => 16,
            'F' => 30,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('A1:F1')->applyFromArray([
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
            $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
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

        // Pastikan no_rekening dianggap teks agar tidak berubah format
        $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        // Format jumlah sebagai Rupiah
        $sheet->getStyle('C:C')->getNumberFormat()->setFormatCode('"Rp" #,##0.00');

        return [];
    }
}
