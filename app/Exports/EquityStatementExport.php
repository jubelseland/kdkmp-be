<?php

namespace App\Exports;

use App\Filament\Pages\EquityStatementReport;
use App\Models\Cooperative;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EquityStatementExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $startDate;

    protected string $endDate;

    protected array $equityData;

    protected ?Cooperative $cooperative = null;

    protected array $rowTypes = []; // Store row types for styling

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->cooperative = Cooperative::find($cooperativeId);

        // Get enhanced equity statement data (same as Page class)
        $page = new EquityStatementReport;
        $page->startDate = $startDate;
        $page->endDate = $endDate;
        $this->equityData = $page->getEquityStatementData();
    }

    public function startCell(): string
    {
        return 'A4'; // Start data from row 4 (after header rows)
    }

    public function collection(): Collection
    {
        $rows = [];

        foreach ($this->equityData['matrix']['rows'] ?? [] as $row) {
            $this->rowTypes[count($rows)] = $row['type'];
            $rows[] = ['type' => $row['type'], 'description' => $row['label']] + ($row['type'] === 'section' ? [] : $row['cells'] + ['total' => $row['total']]);
        }

        return collect($rows);
    }

    public function map($row): array
    {
        return [
            $row['description'] ?? '',
            $row['simpanan_pokok'] ?? null,
            $row['simpanan_wajib'] ?? null,
            $row['shu'] ?? null,
            $row['cadangan'] ?? null,
            $row['hibah'] ?? null,
            $row['oci'] ?? null,
            $row['total'] ?? null,
        ];
    }

    public function headings(): array
    {
        return [
            'Keterangan',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'Sisa Hasil Usaha',
            'Cadangan',
            'Hibah',
            'Penghasilan Komprehensif Lain',
            'Total Ekuitas',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 40,
            'B' => 18,
            'C' => 18,
            'D' => 18,
            'E' => 18,
            'F' => 18,
            'G' => 25,
            'H' => 20,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Header row styling (row 4)
        $sheet->getStyle('A4:H4')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 11,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'], // Red background
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '991B1B'],
                ],
            ],
        ]);

        // Rounded corners for header
        $sheet->getStyle('A4')->applyFromArray([
            'borders' => [
                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
                'left' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
            ],
        ]);
        $sheet->getStyle('H4')->applyFromArray([
            'borders' => [
                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
                'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '991B1B']],
            ],
        ]);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $cooperative = $this->cooperative;

                // Title and period (rows 1-2)
                $sheet->setCellValue('A1', 'LAPORAN PERUBAHAN EKUITAS');
                $sheet->mergeCells('A1:H1');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 16,
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                    ],
                ]);

                if ($cooperative) {
                    $sheet->setCellValue('A2', $cooperative->name);
                    $sheet->mergeCells('A2:H2');
                    $sheet->getStyle('A2')->applyFromArray([
                        'font' => [
                            'size' => 12,
                        ],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                        ],
                    ]);
                }

                $startDateFormatted = Carbon::parse($this->startDate)->format('d/m/Y');
                $endDateFormatted = Carbon::parse($this->endDate)->format('d/m/Y');
                $sheet->setCellValue('A3', 'Periode: '.$startDateFormatted.' s/d '.$endDateFormatted);
                $sheet->mergeCells('A3:H3');
                $sheet->getStyle('A3')->applyFromArray([
                    'font' => [
                        'size' => 11,
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                    ],
                ]);

                // Process data rows
                $currentRow = 4; // Start from row 4 (header)
                $rowData = $this->collection()->toArray();

                foreach ($rowData as $index => $row) {
                    $currentRow++;
                    $rowType = $this->rowTypes[$index] ?? 'item';

                    $rowStyle = $sheet->getStyle("A{$currentRow}:H{$currentRow}");
                    $sheet->getStyle("B{$currentRow}:H{$currentRow}")->getNumberFormat()->setFormatCode('#,##0;(#,##0);"-"');

                    switch ($rowType) {
                        case 'beginning':
                            // Saldo Awal row
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FEF3C7'], // Light yellow
                                ],
                                'borders' => [
                                    'allBorders' => [
                                        'borderStyle' => Border::BORDER_THIN,
                                        'color' => ['rgb' => 'D1D5DB'],
                                    ],
                                ],
                            ]);
                            break;

                        case 'section':
                            // Section header (Perubahan ekuitas, Penambahan modal, etc.)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'borders' => [
                                    'allBorders' => [
                                        'borderStyle' => Border::BORDER_THIN,
                                        'color' => ['rgb' => 'D1D5DB'],
                                    ],
                                ],
                            ]);
                            $sheet->mergeCells("A{$currentRow}:H{$currentRow}");
                            break;

                        case 'item':
                            // Regular item row
                            if ($currentRow % 2 == 0) {
                                $rowStyle->applyFromArray([
                                    'fill' => [
                                        'fillType' => Fill::FILL_SOLID,
                                        'startColor' => ['rgb' => 'FFFFFF'],
                                    ],
                                ]);
                            } else {
                                $rowStyle->applyFromArray([
                                    'fill' => [
                                        'fillType' => Fill::FILL_SOLID,
                                        'startColor' => ['rgb' => 'F9FAFB'],
                                    ],
                                ]);
                            }
                            $rowStyle->applyFromArray([
                                'borders' => [
                                    'allBorders' => [
                                        'borderStyle' => Border::BORDER_THIN,
                                        'color' => ['rgb' => 'D1D5DB'],
                                    ],
                                ],
                            ]);
                            // Indent description
                            $sheet->getStyle("A{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 1,
                                ],
                            ]);
                            break;

                        case 'ending':
                            // Saldo Akhir row
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'D1FAE5'], // Light green
                                ],
                                'borders' => [
                                    'allBorders' => [
                                        'borderStyle' => Border::BORDER_THIN,
                                        'color' => ['rgb' => 'D1D5DB'],
                                    ],
                                ],
                            ]);
                            break;
                    }

                    // Right align numeric columns and format numbers
                    $numericColumns = [
                        'B' => 'simpanan_pokok',
                        'C' => 'simpanan_wajib',
                        'D' => 'shu',
                        'E' => 'cadangan',
                        'F' => 'hibah',
                        'G' => 'oci',
                    ];

                    foreach ($numericColumns as $col => $key) {
                        $cellValue = $row[$key] ?? null;
                        if ($cellValue !== null) {
                            $sheet->getStyle("{$col}{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_RIGHT,
                                ],
                                'numberFormat' => [
                                    'formatCode' => '#,##0',
                                ],
                            ]);
                        }
                    }
                }

                // Set row heights
                $sheet->getRowDimension(1)->setRowHeight(25);
                $sheet->getRowDimension(4)->setRowHeight(30);
            },
        ];
    }

    public function title(): string
    {
        return 'Laporan Perubahan Ekuitas';
    }
}
