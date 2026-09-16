<?php

declare(strict_types=1);

namespace App\Exports\Pimpinan;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanRingkasSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    /**
     * @param  list<list<scalar|null>>  $rows
     * @param  list<int>  $headerRows  1-based row indexes that should use header styling
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly array $rows,
        private readonly array $headerRows = [1],
    ) {}

    /**
     * @return list<list<scalar|null>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 36,
            'B' => 28,
            'C' => 22,
            'D' => 22,
            'E' => 18,
            'F' => 18,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        foreach ($this->headerRows as $row) {
            $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'DC2626'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(22);
        }

        return [];
    }

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
    }
}
