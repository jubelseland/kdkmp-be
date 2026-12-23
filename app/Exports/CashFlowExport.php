<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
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

class CashFlowExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $startDate;

    protected string $endDate;

    protected array $cashFlowData;

    protected ?Cooperative $cooperative = null;

    protected $collectionData = null;

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->cooperative = Cooperative::find($cooperativeId);

        try {
            $service = new FinancialReportService;
            $this->cashFlowData = $service->getCashFlowStatement($cooperativeId, $startDate, $endDate);
        } catch (\Exception $e) {
            // Jika error, set data kosong
            Log::error('Error getting cash flow statement: '.$e->getMessage());
            $this->cashFlowData = [
                'operating_activities' => ['items' => [], 'total' => 0],
                'investing_activities' => ['items' => [], 'total' => 0],
                'financing_activities' => ['items' => [], 'total' => 0],
                'net_cash_flow' => 0,
                'beginning_cash_balance' => 0,
                'ending_cash_balance' => 0,
            ];
        }
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection(): Collection
    {
        $rows = [];

        // KEGIATAN OPERASI
        $rows[] = [
            'type' => 'section',
            'description' => 'KEGIATAN OPERASI',
            'amount' => null,
        ];
        $operatingItems = $this->cashFlowData['operating_activities']['items'] ?? [];
        if (empty($operatingItems)) {
            // Jika tidak ada item, tetap tampilkan subtotal dengan nilai 0
        } else {
            foreach ($operatingItems as $item) {
                $rows[] = [
                    'type' => 'item',
                    'description' => $item['account_name'] ?? $item['description'] ?? 'Item',
                    'amount' => (float) ($item['net_amount'] ?? 0),
                ];
            }
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Jumlah arus kas operasi',
            'amount' => (float) ($this->cashFlowData['operating_activities']['total'] ?? 0),
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];

        // KEGIATAN INVESTASI
        $rows[] = [
            'type' => 'section',
            'description' => 'KEGIATAN INVESTASI',
            'amount' => null,
        ];
        $investingItems = $this->cashFlowData['investing_activities']['items'] ?? [];
        if (empty($investingItems)) {
            // Jika tidak ada item, tetap tampilkan subtotal dengan nilai 0
        } else {
            foreach ($investingItems as $item) {
                $rows[] = [
                    'type' => 'item',
                    'description' => $item['account_name'] ?? $item['description'] ?? 'Item',
                    'amount' => (float) ($item['net_amount'] ?? 0),
                ];
            }
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Jumlah arus kas investasi',
            'amount' => (float) ($this->cashFlowData['investing_activities']['total'] ?? 0),
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];

        // KEGIATAN PENDANAAN
        $rows[] = [
            'type' => 'section',
            'description' => 'KEGIATAN PENDANAAN',
            'amount' => null,
        ];
        $financingItems = $this->cashFlowData['financing_activities']['items'] ?? [];
        if (empty($financingItems)) {
            // Jika tidak ada item, tetap tampilkan subtotal dengan nilai 0
        } else {
            foreach ($financingItems as $item) {
                $rows[] = [
                    'type' => 'item',
                    'description' => $item['account_name'] ?? $item['description'] ?? 'Item',
                    'amount' => (float) ($item['net_amount'] ?? 0),
                ];
            }
        }
        $rows[] = [
            'type' => 'subtotal',
            'description' => 'Jumlah arus kas pendanaan',
            'amount' => (float) ($this->cashFlowData['financing_activities']['total'] ?? 0),
        ];
        $rows[] = [
            'type' => 'empty',
            'description' => '',
            'amount' => null,
        ];

        // SUMMARY
        $rows[] = [
            'type' => 'summary',
            'description' => 'KENAIKAN (PENURUNAN) BERSIH KAS DAN SETARA KAS',
            'amount' => (float) ($this->cashFlowData['net_cash_flow'] ?? 0),
        ];
        $rows[] = [
            'type' => 'summary',
            'description' => 'SALDO KAS DAN SETARA KAS AWAL PERIODE',
            'amount' => (float) ($this->cashFlowData['beginning_cash_balance'] ?? 0),
        ];
        if (abs((float) ($this->cashFlowData['opening_balance_cash'] ?? 0)) >= 0.005) {
            $rows[] = [
                'type' => 'summary',
                'description' => 'SALDO KAS DARI SALDO AWAL MIGRASI',
                'amount' => (float) $this->cashFlowData['opening_balance_cash'],
            ];
        }
        $rows[] = [
            'type' => 'total',
            'description' => 'SALDO KAS DAN SETARA KAS AKHIR PERIODE',
            'amount' => (float) ($this->cashFlowData['ending_cash_balance'] ?? 0),
        ];

        $this->collectionData = collect($rows);

        return $this->collectionData;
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
        // Pastikan amount ditulis sebagai number, termasuk 0
        $amount = $row['amount'] !== null ? (float) $row['amount'] : 0;

        return [
            $row['description'],
            $amount, // Selalu return number, termasuk 0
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
        $startDateFormatted = Carbon::parse($this->startDate)->format('d/m/Y');
        $endDateFormatted = Carbon::parse($this->endDate)->format('d/m/Y');
        $dateText = 'Periode: '.$startDateFormatted.' s/d '.$endDateFormatted;

        // Add header rows
        // Row 1: Title "LAPORAN ARUS KAS"
        $sheet->setCellValue('A1', 'LAPORAN ARUS KAS');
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

                // Get collection data (gunakan yang sudah disimpan untuk menghindari double call)
                $collection = $this->collectionData ?? $this->collection();

                // Pastikan kita iterate dengan benar
                foreach ($collection as $row) {
                    $rowType = $row['type'] ?? 'item';
                    $rowStyle = $sheet->getStyle("A{$currentRow}:B{$currentRow}");

                    // Pastikan description ditulis (jika belum ditulis oleh WithMapping)
                    if ($row['description'] !== null && $row['description'] !== '') {
                        $sheet->setCellValue("A{$currentRow}", $row['description']);
                    }

                    // Style based on row type
                    switch ($rowType) {
                        case 'section':
                            // Section header (KEGIATAN OPERASI, KEGIATAN INVESTASI, KEGIATAN PENDANAAN) - hanya bold, tanpa background
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 12,
                                ],
                            ]);
                            break;

                        case 'item':
                            // Regular item - tanpa background dan border (clean)
                            $sheet->getStyle("A{$currentRow}")->applyFromArray([
                                'alignment' => [
                                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                                    'indent' => 2,
                                ],
                            ]);
                            // Pastikan nilai ditulis ke cell (termasuk 0)
                            $amount = $row['amount'] !== null ? (float) $row['amount'] : 0;
                            $sheet->setCellValue("B{$currentRow}", $amount);
                            $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                ->setFormatCode('#,##0');
                            $sheet->getStyle("B{$currentRow}")->getAlignment()
                                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            break;

                        case 'subtotal':
                            // Subtotal (Jumlah arus kas...) - bold dengan background light blue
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
                            // Pastikan nilai ditulis ke cell (termasuk 0)
                            $amount = $row['amount'] !== null ? (float) $row['amount'] : 0;
                            $sheet->setCellValue("B{$currentRow}", $amount);
                            $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                ->setFormatCode('#,##0');
                            $sheet->getStyle("B{$currentRow}")->getAlignment()
                                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            break;

                        case 'summary':
                            // Summary (KENAIKAN, SALDO AWAL) - bold tanpa background
                            $rowStyle->applyFromArray([
                                'font' => [
                                    'bold' => true,
                                    'size' => 11,
                                ],
                            ]);
                            // Pastikan nilai ditulis ke cell (termasuk 0)
                            $amount = $row['amount'] !== null ? (float) $row['amount'] : 0;
                            $sheet->setCellValue("B{$currentRow}", $amount);
                            $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                ->setFormatCode('#,##0');
                            $sheet->getStyle("B{$currentRow}")->getAlignment()
                                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                            break;

                        case 'total':
                            // Total (SALDO AKHIR) - bold dengan background light blue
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
                            // Pastikan nilai ditulis ke cell (termasuk 0)
                            $amount = $row['amount'] !== null ? (float) $row['amount'] : 0;
                            $sheet->setCellValue("B{$currentRow}", $amount);
                            $sheet->getStyle("B{$currentRow}")->getNumberFormat()
                                ->setFormatCode('#,##0');
                            $sheet->getStyle("B{$currentRow}")->getAlignment()
                                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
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
        return 'Laporan Arus Kas';
    }
}
