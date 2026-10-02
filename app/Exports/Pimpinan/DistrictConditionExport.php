<?php

declare(strict_types=1);

namespace App\Exports\Pimpinan;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DistrictConditionExport implements FromCollection, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function __construct(
        private readonly Collection $rows,
        private readonly ?string $periodLabel = null,
    ) {}

    public function collection(): Collection
    {
        return $this->rows->values();
    }

    public function headings(): array
    {
        return [
            'Periode',
            'Mode data',
            'Kecamatan',
            'Total KDKMP',
            'Prioritas',
            'Perlu Pembinaan',
            'Cukup',
            'Baik',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, scalar|null>
     */
    public function map($row): array
    {
        $mode = ($row['data_mode'] ?? 'live') === 'snapshot'
            ? 'Terkunci (periode)'
            : 'Data terkini';

        return [
            $this->periodLabel ?? 'Semua periode',
            $mode,
            $row['district'] ?? '-',
            $row['total'] ?? 0,
            $row['prioritas'] ?? 0,
            $row['perlu_pembinaan'] ?? 0,
            $row['cukup'] ?? 0,
            $row['baik'] ?? 0,
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 22,
            'B' => 18,
            'C' => 28,
            'D' => 14,
            'E' => 12,
            'F' => 18,
            'G' => 12,
            'H' => 12,
        ];
    }

    public function styles(Worksheet $sheet): array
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

        $lastRow = $this->collection()->count() + 1;

        if ($lastRow > 1) {
            $sheet->getStyle("A2:H{$lastRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E5E7EB'],
                    ],
                ],
            ]);
        }

        return [];
    }

    public function title(): string
    {
        return 'Kondisi Kecamatan';
    }
}
