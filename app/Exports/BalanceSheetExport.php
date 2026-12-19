<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Services\FinancialReportService;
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

class BalanceSheetExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $reportDate;

    protected array $balanceSheetData;

    protected ?Cooperative $cooperative = null;

    public function __construct(int $cooperativeId, string $reportDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->reportDate = $reportDate;
        $this->cooperative = Cooperative::find($cooperativeId);

        $service = new FinancialReportService;
        $this->balanceSheetData = $service->getBalanceSheet($cooperativeId, $reportDate);
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows, tanpa summary cards)
    }

    public function collection(): Collection
    {
        $rows = [];

        // ASET
        $rows[] = [
            'type' => 'section',
            'description' => 'ASET',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'subsection',
            'description' => 'Aset Lancar',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['assets']['current_assets'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Aset Lancar',
            'amount' => (float) $this->balanceSheetData['assets']['total_current_assets'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'subsection',
            'description' => 'Aset Tetap',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['assets']['fixed_assets'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) ($item['net_amount'] ?? $item['amount']),
            ];
            // Add depreciation line if exists
            if (isset($item['depreciation_amount']) && $item['depreciation_amount'] > 0) {
                $depAccountCode = isset($item['depreciation_account']) ? ' ('.$item['depreciation_account']['account_code'].')' : '';
                $rows[] = [
                    'type' => 'depreciation',
                    'description' => '  Dikurangi: Akumulasi Penyusutan'.$depAccountCode,
                    'amount' => (float) -$item['depreciation_amount'],
                ];
            }
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Aset Tetap',
            'amount' => (float) $this->balanceSheetData['assets']['total_fixed_assets'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'subsection',
            'description' => 'Aset Tak Berwujud',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['assets']['intangible_assets'] ?? [] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) ($item['net_amount'] ?? $item['amount']),
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Aset Tak Berwujud',
            'amount' => (float) ($this->balanceSheetData['assets']['total_intangible_assets'] ?? 0),
        ];
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Aset',
            'amount' => (float) $this->balanceSheetData['assets']['total_assets'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];

        // LIABILITAS
        $rows[] = [
            'type' => 'section',
            'description' => 'KEWAJIBAN',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'subsection',
            'description' => 'Kewajiban Jangka Pendek',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['liabilities']['current_liabilities'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Kewajiban Jangka Pendek',
            'amount' => (float) $this->balanceSheetData['liabilities']['total_current_liabilities'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'subsection',
            'description' => 'Kewajiban Jangka Panjang',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['liabilities']['long_term_liabilities'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Kewajiban Jangka Panjang',
            'amount' => (float) $this->balanceSheetData['liabilities']['total_long_term_liabilities'],
        ];
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Kewajiban',
            'amount' => (float) $this->balanceSheetData['liabilities']['total_liabilities'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];

        // EKUITAS
        $rows[] = [
            'type' => 'section',
            'description' => 'EKUITAS',
            'amount' => null,
        ];
        foreach ($this->balanceSheetData['equity']['equity_accounts'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => (filled($item['account_code']) ? $item['account_code'].' - ' : '').$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Ekuitas',
            'amount' => (float) $this->balanceSheetData['equity']['total_equity'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'grandtotal',
            'description' => 'Total Kewajiban dan Ekuitas',
            'amount' => (float) $this->balanceSheetData['total_liabilities_and_equity'],
        ];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Keterangan',
            'Jumlah (Rp)',
        ];
    }

    public function map($row): array
    {
        // Hanya return description dan amount, tanpa type
        return [
            $row['description'],
            $row['amount'] !== null ? (float) $row['amount'] : '',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 60,  // Keterangan
            'B' => 20,  // Jumlah
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Get cooperative name
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';

        // Format date
        $dateFormatted = Carbon::parse($this->reportDate)->format('d/m/Y');
        $dateText = 'Per Tanggal: '.$dateFormatted;

        // Add header rows
        // Row 1: Title "LAPORAN POSISI KEUANGAN"
        $sheet->setCellValue('A1', 'LAPORAN POSISI KEUANGAN');
        $sheet->mergeCells('A1:B1');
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
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Row 2: Cooperative name
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:B2');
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
        $sheet->getRowDimension(2)->setRowHeight(25);

        // Row 3: Date
        $sheet->setCellValue('A3', $dateText);
        $sheet->mergeCells('A3:B3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => [
                'size' => 12,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);

        // Row 4: Empty (spacing)
        $sheet->getRowDimension(4)->setRowHeight(10);

        // Row 5: Headers (from WithHeadings) - Background merah dengan teks putih (konsisten dengan Neraca Saldo & Buku Besar)
        $sheet->getStyle('A5:B5')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'], // Red-600 (sesuai tema aplikasi, konsisten dengan Neraca Saldo & Buku Besar)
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
                    $rowStyle = $sheet->getStyle("A{$currentRow}:B{$currentRow}");

                    // Tidak perlu border untuk semua rows (clean format, sesuai gambar)
                    // Hanya total rows yang punya background color untuk emphasis

                    // Style based on row type
                    switch ($rowType) {
                        case 'section':
                            // Section header (ASET, KEWAJIBAN, EKUITAS) - hanya bold, tanpa background (sesuai gambar)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 12,
                                ],
                            ]);
                            break;

                        case 'subsection':
                            // Subsection header (Aset Lancar, Aset Tetap, etc.) - hanya bold, tanpa background (sesuai gambar)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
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

                        case 'item':
                            // Regular item - tanpa background dan border (clean, sesuai gambar)
                            $sheet->getStyle("A{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 2,
                                ],
                            ]);
                            if ($row['amount'] !== null) {
                                $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}")->getAlignment()
                                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            }
                            break;

                        case 'depreciation':
                            // Depreciation line (indented more) - tanpa background dan border (clean, sesuai gambar)
                            $sheet->getStyle("A{$currentRow}")->applyFromArray([
                                'font' => [
                                    'italic' => true,
                                ],
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 3,
                                ],
                            ]);
                            if ($row['amount'] !== null) {
                                $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}")->getAlignment()
                                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            }
                            break;

                        case 'subtotal':
                            // Subtotal (Total Aset Lancar, etc.) - bold dengan background light blue (sesuai gambar)
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                                'fill' => [
                                    'fillType' => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'DBEAFE'], // Light blue
                                ],
                            ]);
                            $sheet->getStyle("A{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 1,
                                ],
                            ]);
                            if ($row['amount'] !== null) {
                                $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}")->getAlignment()
                                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            }
                            break;

                        case 'total':
                            // Total (Total Aset, Total Kewajiban, Total Ekuitas) - bold dengan background light blue (sesuai gambar)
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
                            if ($row['amount'] !== null) {
                                $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}")->getAlignment()
                                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            }
                            break;

                        case 'grandtotal':
                            // Grand total (Total Kewajiban dan Ekuitas) - bold dengan background light blue (sesuai gambar)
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
                            if ($row['amount'] !== null) {
                                $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}")->getAlignment()
                                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            }
                            break;

                        case 'empty':
                            // Empty row (spacing)
                            $sheet->getRowDimension($currentRow)->setRowHeight(5);
                            break;
                    }

                    $currentRow++;
                }
            },
        ];
    }

    public function title(): string
    {
        return 'Laporan Posisi Keuangan';
    }
}
