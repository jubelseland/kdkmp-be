<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use App\Models\Cooperative;
use App\Services\FinancialReportService;
use Carbon\Carbon;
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

class IncomeStatementExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $startDate;

    protected string $endDate;

    protected array $incomeStatementData;

    protected ?Cooperative $cooperative = null;

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->cooperative = Cooperative::find($cooperativeId);

        $service = new FinancialReportService;
        $this->incomeStatementData = $service->getIncomeStatement($cooperativeId, $startDate, $endDate);
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection(): Collection
    {
        $rows = [];

        // PENDAPATAN
        $rows[] = [
            'type' => 'section',
            'code' => '',
            'name' => 'PENDAPATAN',
            'amount' => null,
        ];

        $units = collect(array_keys($this->incomeStatementData['revenues'] ?? []))
            ->merge(array_keys($this->incomeStatementData['cogs'] ?? []))
            ->unique()
            ->values();

        foreach ($units as $unitName) {
            $revenues = $this->incomeStatementData['revenues'][$unitName] ?? [];
            $unitCogsRows = $this->incomeStatementData['cogs'][$unitName] ?? [];

            // Unit header
            $rows[] = [
                'type' => 'unit',
                'code' => '',
                'name' => '* '.$unitName,
                'amount' => null,
            ];

            // Revenue items
            foreach ($revenues as $revenue) {
                $rows[] = [
                    'type' => 'item',
                    'code' => $revenue['code'],
                    'name' => $revenue['name'],
                    'amount' => (float) $revenue['amount'],
                ];
            }

            // HPP items per unit (jika ada)
            $unitCOGS = collect($unitCogsRows)->sum('amount');
            if ($unitCOGS > 0) {
                foreach ($unitCogsRows as $cogs) {
                    $rows[] = [
                        'type' => 'item',
                        'code' => $cogs['code'],
                        'name' => $cogs['name'],
                        'amount' => (float) $cogs['amount'],
                    ];
                }
            }

            // Laba Kotor per Unit (setelah HPP)
            $unitRevenue = collect($revenues)->sum('amount');
            $unitGrossProfit = $unitRevenue - $unitCOGS;

            if ($unitCOGS > 0) {
                // Ada HPP, tampilkan Laba Kotor
                $rows[] = [
                    'type' => 'subtotal',
                    'code' => '',
                    'name' => '  Laba Kotor '.$unitName,
                    'amount' => $unitGrossProfit,
                ];
            } else {
                // Tidak ada HPP (seperti Unit Simpan Pinjam), tampilkan Laba Hasil
                $rows[] = [
                    'type' => 'subtotal',
                    'code' => '',
                    'name' => '  Laba Hasil '.$unitName,
                    'amount' => $unitRevenue,
                ];
            }
        }

        // Total Pendapatan (sebelum dikurangi HPP)
        $rows[] = [
            'type' => 'total',
            'code' => '',
            'name' => 'Total Pendapatan',
            'amount' => $this->incomeStatementData['total_revenue'],
        ];

        // BEBAN
        $rows[] = [
            'type' => 'section',
            'code' => '',
            'name' => 'BEBAN',
            'amount' => null,
        ];

        // Tampilkan semua beban, kecuali 5401 (Beban Lainnya) yang ditampilkan di blok Pendapatan/Beban Lain-lain
        foreach ($this->incomeStatementData['expenses'] as $expense) {
            if (($expense['code'] ?? null) === '5401') {
                continue;
            }

            $rows[] = [
                'type' => 'item',
                'code' => $expense['code'],
                'name' => $expense['name'],
                'amount' => (float) $expense['amount'],
            ];
        }

        // Total Beban (exclude 5401 untuk konsisten dengan tampilan web)
        $displayTotalExpenses = collect($this->incomeStatementData['expenses'] ?? [])
            ->reject(fn ($expense) => ($expense['code'] ?? null) === '5401')
            ->sum('amount');

        $rows[] = [
            'type' => 'total',
            'code' => '',
            'name' => 'Total Beban',
            'amount' => $displayTotalExpenses,
        ];

        $rows[] = [
            'type' => 'spacer',
            'code' => '',
            'name' => '',
            'amount' => null,
        ];

        // PENDAPATAN/BEBAN LAIN-LAIN
        // Tampilkan semua akun Pendapatan Non Operasional (42xx) dan 5401 (Beban Lainnya),
        // serta total netonya (semua 42xx - 5401), konsisten dengan tampilan web.
        $allOtherIncome = collect($this->incomeStatementData['other_income'] ?? []);
        $totalOtherIncome = $allOtherIncome->sum('amount');

        $bebanLainLain = 0;
        $bebanLainLainName = 'Beban Lainnya';
        foreach ($this->incomeStatementData['expenses'] ?? [] as $expense) {
            if (($expense['code'] ?? null) === '5401') {
                $bebanLainLain = $expense['amount'] ?? 0;
                $bebanLainLainName = $expense['name'] ?? 'Beban Lainnya';
                break;
            }
        }

        $netPendapatanBebanLainLain = $totalOtherIncome - $bebanLainLain;

        if ($totalOtherIncome > 0 || $bebanLainLain > 0) {
            $rows[] = [
                'type' => 'section',
                'code' => '',
                'name' => 'PENDAPATAN/BEBAN LAIN-LAIN',
                'amount' => null,
            ];

            // Tampilkan semua akun Pendapatan Non Operasional (42xx)
            foreach ($allOtherIncome as $otherIncome) {
                if ($otherIncome['amount'] > 0) {
                    $rows[] = [
                        'type' => 'item',
                        'code' => $otherIncome['code'],
                        'name' => $otherIncome['name'],
                        'amount' => (float) $otherIncome['amount'],
                    ];
                }
            }

            if ($bebanLainLain > 0) {
                $rows[] = [
                    'type' => 'item',
                    'code' => '5401',
                    'name' => $bebanLainLainName,
                    'amount' => (float) $bebanLainLain,
                ];
            }

            // Total Pendapatan/Beban Lain-lain (net semua 42xx - 5401)
            $rows[] = [
                'type' => 'total',
                'code' => '',
                'name' => 'Total Pendapatan/Beban Lain-lain',
                'amount' => (float) $netPendapatanBebanLainLain,
            ];

            $rows[] = [
                'type' => 'spacer',
                'code' => '',
                'name' => '',
                'amount' => null,
            ];
        }

        // SUMMARY
        $rows[] = [
            'type' => 'summary',
            'code' => '',
            'name' => 'SHU BERSIH SEBELUM PAJAK',
            'amount' => $this->incomeStatementData['income_before_tax'],
        ];

        $rows[] = [
            'type' => 'summary',
            'code' => '',
            'name' => $this->incomeStatementData['tax_label'] ?? 'Pajak penghasilan badan',
            'amount' => $this->incomeStatementData['tax'],
        ];

        $rows[] = [
            'type' => 'summary',
            'code' => '',
            'name' => 'SHU BERSIH SETELAH PAJAK',
            'amount' => $this->incomeStatementData['net_income'],
        ];

        // Selalu tampilkan Penghasilan Komprehensif Lain (walaupun 0)
        $rows[] = [
            'type' => 'summary',
            'code' => '',
            'name' => 'Penghasilan Komprehensif Lain',
            'amount' => $this->incomeStatementData['other_comprehensive_income'],
        ];

        $rows[] = [
            'type' => 'summary',
            'code' => '',
            'name' => 'PENGHASILAN KOMPREHENSIF (SHU)',
            'amount' => $this->incomeStatementData['comprehensive_income'],
        ];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Kode Akun',
            'Nama Akun',
            'Jumlah',
        ];
    }

    public function map($row): array
    {
        return [
            $row['code'],
            $row['name'],
            $row['amount'] !== null ? (float) $row['amount'] : '',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 15,  // Kode Akun
            'B' => 60,  // Nama Akun
            'C' => 20,  // Jumlah
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Get cooperative name
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';

        // Format period
        $startDateFormatted = Carbon::parse($this->startDate)->format('d/m/Y');
        $endDateFormatted = Carbon::parse($this->endDate)->format('d/m/Y');
        $periodText = 'Periode: '.$startDateFormatted.' - '.$endDateFormatted;

        // Add header rows
        // Row 1: Title "LAPORAN PERHITUNGAN HASIL USAHA"
        $sheet->setCellValue('A1', 'LAPORAN PERHITUNGAN HASIL USAHA');
        $sheet->mergeCells('A1:C1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Row 2: Cooperative name
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:C2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Row 3: Period
        $sheet->setCellValue('A3', $periodText);
        $sheet->mergeCells('A3:C3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => [
                'size' => 12,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Row 4: Empty
        $sheet->setCellValue('A4', '');
        $sheet->mergeCells('A4:C4');

        // Row 5: Headers (from WithHeadings)
        $sheet->getStyle('A5:C5')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'], // Red header like TrialBalanceExport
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

        // Set header row height
        $sheet->getRowDimension(5)->setRowHeight(25);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $highestRow = $sheet->getHighestRow();

                // Style data rows
                $dataStartRow = 6; // After header row (row 5)
                $currentRow = $dataStartRow;

                // Get collection data
                $collection = $this->collection();
                foreach ($collection as $row) {
                    $rowType = $row['type'];
                    $rowStyle = $sheet->getStyle("A{$currentRow}:C{$currentRow}");

                    // Apply borders to all rows
                    $rowStyle->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['rgb' => '000000'],
                            ],
                        ],
                    ]);

                    // Style based on row type
                    switch ($rowType) {
                        case 'section':
                            // Section header (PENDAPATAN, BEBAN, etc.)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 12,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'D1FAE5'], // Light green
                                ],
                            ]);
                            break;

                        case 'unit':
                            // Unit header (* Gerai Sembako, etc.)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'F3F4F6'], // Light gray
                                ],
                            ]);
                            // Indent name column
                            $sheet->getStyle("B{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 1,
                                ],
                            ]);
                            break;

                        case 'item':
                            // Regular item row
                            // Alternate row colors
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
                            // Indent name column
                            $sheet->getStyle("B{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 2,
                                ],
                            ]);
                            break;

                        case 'subtotal':
                            // Subtotal (Laba Kotor per Unit)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FEF3C7'], // Light yellow
                                ],
                            ]);
                            // Indent name column
                            $sheet->getStyle("B{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 1,
                                ],
                            ]);
                            break;

                        case 'total':
                            // Total row
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 12,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'E5E7EB'], // Gray
                                ],
                            ]);
                            break;

                        case 'summary':
                            // Summary row (SHU, Pajak, etc.)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 12,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'DBEAFE'], // Light blue
                                ],
                            ]);
                            break;

                        case 'spacer':
                            // Empty row
                            $rowStyle->applyFromArray([
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FFFFFF'],
                                ],
                            ]);
                            break;
                    }

                    // Right align amount column for numeric rows
                    if ($row['amount'] !== null) {
                        $sheet->getStyle("C{$currentRow}")->applyFromArray([
                            'alignment' => [
                                'horizontal' => Alignment::HORIZONTAL_RIGHT,
                            ],
                            'numberFormat' => [
                                'formatCode' => '#,##0',
                            ],
                        ]);
                    }

                    $currentRow++;
                }

                // Auto-size columns
                foreach (range('A', 'C') as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(false);
                }
            },
        ];
    }

    public function title(): string
    {
        return 'Laporan PHU';
    }
}
