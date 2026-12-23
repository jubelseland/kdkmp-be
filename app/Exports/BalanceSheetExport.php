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

    protected ?string $compareDate = null;

    /** @var array<string, mixed>|null */
    protected ?array $compareData = null;

    protected ?Cooperative $cooperative = null;

    public function __construct(int $cooperativeId, string $reportDate, ?string $compareDate = null)
    {
        $this->cooperativeId = $cooperativeId;
        $this->reportDate = $reportDate;
        $this->cooperative = Cooperative::find($cooperativeId);

        $service = new FinancialReportService;
        $this->balanceSheetData = $service->getBalanceSheet($cooperativeId, $reportDate);

        if ($compareDate) {
            $this->compareDate = $compareDate;
            $this->compareData = $service->getBalanceSheet($cooperativeId, $compareDate);
        }
    }

    protected function lastColumn(): string
    {
        return $this->compareData ? 'D' : 'B';
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows, tanpa summary cards)
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    protected function buildRows(array $data): array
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
        foreach ($data['assets']['current_assets'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Aset Lancar',
            'amount' => (float) $data['assets']['total_current_assets'],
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
        foreach ($data['assets']['fixed_assets'] as $item) {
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
            'amount' => (float) $data['assets']['total_fixed_assets'],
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
        foreach ($data['assets']['intangible_assets'] ?? [] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) ($item['net_amount'] ?? $item['amount']),
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Aset Tak Berwujud',
            'amount' => (float) ($data['assets']['total_intangible_assets'] ?? 0),
        ];
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Aset',
            'amount' => (float) $data['assets']['total_assets'],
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
        foreach ($data['liabilities']['current_liabilities'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Kewajiban Jangka Pendek',
            'amount' => (float) $data['liabilities']['total_current_liabilities'],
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
        foreach ($data['liabilities']['long_term_liabilities'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => $item['account_code'].' - '.$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Total Kewajiban Jangka Panjang',
            'amount' => (float) $data['liabilities']['total_long_term_liabilities'],
        ];
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Kewajiban',
            'amount' => (float) $data['liabilities']['total_liabilities'],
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
        foreach ($data['equity']['equity_accounts'] as $item) {
            $rows[] = [
                'type' => 'item',
                'description' => (filled($item['account_code']) ? $item['account_code'].' - ' : '').$item['account_name'],
                'amount' => (float) $item['amount'],
            ];
        }
        $rows[] = [
            'type' => 'total',
            'description' => 'Total Ekuitas',
            'amount' => (float) $data['equity']['total_equity'],
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];
        $rows[] = [
            'type' => 'grandtotal',
            'description' => 'Total Kewajiban dan Ekuitas',
            'amount' => (float) $data['total_liabilities_and_equity'],
        ];

        return $rows;
    }

    public function collection(): Collection
    {
        $rows = $this->buildRows($this->balanceSheetData);

        if ($this->compareData) {
            $compare = [];

            foreach ($this->buildRows($this->compareData) as $row) {
                $compare[$row['type'].'|'.$row['description']] = $row['amount'];
            }

            foreach ($rows as &$row) {
                $row['compare'] = $row['amount'] === null ? null : (float) ($compare[$row['type'].'|'.$row['description']] ?? 0);
            }
            unset($row);
        }

        return collect($rows);
    }

    public function headings(): array
    {
        if (! $this->compareData) {
            return ['Keterangan', 'Jumlah (Rp)'];
        }

        return [
            'Keterangan',
            Carbon::parse($this->reportDate)->format('d/m/Y'),
            Carbon::parse($this->compareDate)->format('d/m/Y'),
            'Selisih',
        ];
    }

    public function map($row): array
    {
        // Hanya return description dan amount, tanpa type
        $amount = $row['amount'] !== null ? (float) $row['amount'] : '';

        if (! $this->compareData) {
            return [$row['description'], $amount];
        }

        $compare = $row['compare'] ?? null;

        return [$row['description'], $amount, $compare ?? '', $amount !== '' && $compare !== null ? $amount - $compare : ''];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 60,  // Keterangan
            'B' => 20,  // Jumlah
            'C' => 20,  // Pembanding
            'D' => 20,  // Selisih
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
        $sheet->mergeCells('A1:'.$this->lastColumn().'1');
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
        $sheet->mergeCells('A2:'.$this->lastColumn().'2');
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
        $sheet->mergeCells('A3:'.$this->lastColumn().'3');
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
        $sheet->getStyle('A5:'.$this->lastColumn().'5')->applyFromArray([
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
                $lastCol = $this->lastColumn();

                // Style data rows
                $dataStartRow = 6; // After header row (row 5)
                $currentRow = $dataStartRow;

                // Get collection data
                $collection = $this->collection();
                foreach ($collection as $row) {
                    $rowType = $row['type'];
                    $rowStyle = $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}");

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
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()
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
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()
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
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()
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
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()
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
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getNumberFormat()
                                    ->setFormatCode('#,##0');
                                $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()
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
