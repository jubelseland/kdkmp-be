<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use App\Models\Cooperative;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;

class EquityStatementExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths, WithCustomStartCell, WithEvents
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
        $page = new \App\Filament\Pages\EquityStatementReport();
        $page->pageFilters = [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
        $this->equityData = $page->getEquityStatementData();
    }

    public function startCell(): string
    {
        return 'A4'; // Start data from row 4 (after header rows)
    }

    public function collection(): Collection
    {
        $rows = [];

        // Get account balances for each category
        $modalPokok = collect($this->equityData['grouped_accounts']['modal'] ?? [])->firstWhere('account_code', '3101');
        $modalWajib = collect($this->equityData['grouped_accounts']['modal'] ?? [])->firstWhere('account_code', '3102');
        $shu = collect($this->equityData['grouped_accounts']['shu'] ?? [])->firstWhere('account_code', '3106');
        $cadangan = collect($this->equityData['grouped_accounts']['cadangan'] ?? []);
        $hibah = collect($this->equityData['grouped_accounts']['hibah'] ?? [])->firstWhere('account_code', '3103');

        // Calculate ending balances
        $modalPokokBegin = $modalPokok['beginning_balance'] ?? 0;
        $modalPokokAdd = $this->equityData['breakdown']['penambahan_modal_pokok'] ?? 0;
        $modalPokokRed = $this->equityData['breakdown']['pengurangan_modal_pokok'] ?? 0;
        $totalModalPokok = $modalPokokBegin + $modalPokokAdd - $modalPokokRed;

        $modalWajibBegin = $modalWajib['beginning_balance'] ?? 0;
        $modalWajibAdd = $this->equityData['breakdown']['penambahan_modal_wajib'] ?? 0;
        $modalWajibRed = $this->equityData['breakdown']['pengurangan_modal_wajib'] ?? 0;
        $totalModalWajib = $modalWajibBegin + $modalWajibAdd - $modalWajibRed;

        $shuBegin = $shu['beginning_balance'] ?? 0;
        $shuAdd = $this->equityData['breakdown']['sisa_hasil_usaha'] ?? 0;
        $shuRed = $this->equityData['breakdown']['pembagian_shu'] ?? 0;
        $totalShu = $shuBegin + $shuAdd - $shuRed;

        $cadanganBegin = $cadangan->sum('beginning_balance');
        $cadanganAdd = $this->equityData['breakdown']['pembagian_shu'] ?? 0;
        $totalCadangan = $cadanganBegin + $cadanganAdd;

        $hibahBegin = $hibah['beginning_balance'] ?? 0;
        $hibahAdd = $this->equityData['breakdown']['penerimaan_hibah'] ?? 0;
        $totalHibah = $hibahBegin + $hibahAdd;

        // OCI (Penghasilan Komprehensif Lain) - Akun 3107
        $oci = collect($this->equityData['grouped_accounts']['other'] ?? [])->firstWhere('account_code', '3107');
        $ociBegin = $oci['beginning_balance'] ?? 0;
        $ociPeriod = $this->equityData['breakdown']['penghasilan_komprehensif_lain'] ?? 0;
        $totalOci = $ociBegin + $ociPeriod;

        // Saldo Awal
        $startDateFormatted = Carbon::parse($this->equityData['period_start'])->subDay()->format('d M Y');
        $rowIndex = count($rows);
        $this->rowTypes[$rowIndex] = 'beginning';
        $rows[] = [
            'type' => 'beginning',
            'description' => 'Saldo ' . $startDateFormatted,
            'simpanan_pokok' => ($modalPokokBegin ?? 0) > 0 ? $modalPokokBegin : null,
            'simpanan_wajib' => ($modalWajibBegin ?? 0) > 0 ? $modalWajibBegin : null,
            'shu' => ($shuBegin ?? 0) > 0 ? $shuBegin : null,
            'cadangan' => $cadanganBegin > 0 ? $cadanganBegin : null,
            'hibah' => ($hibahBegin ?? 0) > 0 ? $hibahBegin : null,
            'oci' => ($ociBegin ?? 0) > 0 ? $ociBegin : null,
        ];

        // Perubahan Ekuitas Header
        $year = Carbon::parse($this->equityData['period_start'])->format('Y');
        $rowIndex = count($rows);
        $this->rowTypes[$rowIndex] = 'section';
        $rows[] = [
            'type' => 'section',
            'description' => 'Perubahan ekuitas di ' . $year . ':',
            'simpanan_pokok' => null,
            'simpanan_wajib' => null,
            'shu' => null,
            'cadangan' => null,
            'hibah' => null,
            'oci' => null,
        ];

        // Sisa Hasil Usaha
        if (($this->equityData['breakdown']['sisa_hasil_usaha'] ?? 0) != 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'item';
            $rows[] = [
                'type' => 'item',
                'description' => 'Sisa hasil usaha',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => $this->equityData['breakdown']['sisa_hasil_usaha'],
                'cadangan' => null,
                'hibah' => null,
                'oci' => null,
            ];
        }

        // Penghasilan Komprehensif Lain
        if (($this->equityData['breakdown']['penghasilan_komprehensif_lain'] ?? 0) != 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'item';
            $rows[] = [
                'type' => 'item',
                'description' => 'Penghasilan komprehensif lain',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => null,
                'cadangan' => null,
                'hibah' => null,
                'oci' => $ociPeriod,
            ];
        }

        // Pembagian Sisa Hasil Usaha
        if (($this->equityData['breakdown']['pembagian_shu'] ?? 0) > 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'item';
            $rows[] = [
                'type' => 'item',
                'description' => 'Pembagian Sisa Hasil Usaha',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => -$this->equityData['breakdown']['pembagian_shu'],
                'cadangan' => $this->equityData['breakdown']['pembagian_shu'],
                'hibah' => null,
                'oci' => null,
            ];
        }

        // Penerimaan Hibah
        if (($this->equityData['breakdown']['penerimaan_hibah'] ?? 0) > 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'item';
            $rows[] = [
                'type' => 'item',
                'description' => 'Penerimaan Hibah',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => null,
                'cadangan' => null,
                'hibah' => $this->equityData['breakdown']['penerimaan_hibah'],
                'oci' => null,
            ];
        }

        // Penambahan Modal
        if (($this->equityData['breakdown']['penambahan_modal_pokok'] ?? 0) > 0 || ($this->equityData['breakdown']['penambahan_modal_wajib'] ?? 0) > 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'section';
            $rows[] = [
                'type' => 'section',
                'description' => 'Penambahan modal',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => null,
                'cadangan' => null,
                'hibah' => null,
                'oci' => null,
            ];

            if (($this->equityData['breakdown']['penambahan_modal_pokok'] ?? 0) > 0) {
                $rowIndex = count($rows);
                $this->rowTypes[$rowIndex] = 'item';
                $rows[] = [
                    'type' => 'item',
                    'description' => 'Simpanan Pokok',
                    'simpanan_pokok' => $this->equityData['breakdown']['penambahan_modal_pokok'],
                    'simpanan_wajib' => null,
                    'shu' => null,
                    'cadangan' => null,
                    'hibah' => null,
                    'oci' => null,
                ];
            }

            if (($this->equityData['breakdown']['penambahan_modal_wajib'] ?? 0) > 0) {
                $rowIndex = count($rows);
                $this->rowTypes[$rowIndex] = 'item';
                $rows[] = [
                    'type' => 'item',
                    'description' => 'Simpanan Wajib',
                    'simpanan_pokok' => null,
                    'simpanan_wajib' => $this->equityData['breakdown']['penambahan_modal_wajib'],
                    'shu' => null,
                    'cadangan' => null,
                    'hibah' => null,
                    'oci' => null,
                ];
            }
        }

        // Pengurangan Modal
        if (($this->equityData['breakdown']['pengurangan_modal_pokok'] ?? 0) > 0 || ($this->equityData['breakdown']['pengurangan_modal_wajib'] ?? 0) > 0) {
            $rowIndex = count($rows);
            $this->rowTypes[$rowIndex] = 'section';
            $rows[] = [
                'type' => 'section',
                'description' => 'Pengurangan modal',
                'simpanan_pokok' => null,
                'simpanan_wajib' => null,
                'shu' => null,
                'cadangan' => null,
                'hibah' => null,
                'oci' => null,
            ];

            if (($this->equityData['breakdown']['pengurangan_modal_pokok'] ?? 0) > 0) {
                $rowIndex = count($rows);
                $this->rowTypes[$rowIndex] = 'item';
                $rows[] = [
                    'type' => 'item',
                    'description' => 'Simpanan Pokok',
                    'simpanan_pokok' => -$this->equityData['breakdown']['pengurangan_modal_pokok'],
                    'simpanan_wajib' => null,
                    'shu' => null,
                    'cadangan' => null,
                    'hibah' => null,
                    'oci' => null,
                ];
            }

            if (($this->equityData['breakdown']['pengurangan_modal_wajib'] ?? 0) > 0) {
                $rowIndex = count($rows);
                $this->rowTypes[$rowIndex] = 'item';
                $rows[] = [
                    'type' => 'item',
                    'description' => 'Simpanan Wajib',
                    'simpanan_pokok' => null,
                    'simpanan_wajib' => -$this->equityData['breakdown']['pengurangan_modal_wajib'],
                    'shu' => null,
                    'cadangan' => null,
                    'hibah' => null,
                    'oci' => null,
                ];
            }
        }

        // Saldo Akhir
        $endDateFormatted = Carbon::parse($this->equityData['period_end'])->format('d M Y');
        $rowIndex = count($rows);
        $this->rowTypes[$rowIndex] = 'ending';
        $rows[] = [
            'type' => 'ending',
            'description' => 'Saldo ' . $endDateFormatted,
            'simpanan_pokok' => $totalModalPokok > 0 ? $totalModalPokok : null,
            'simpanan_wajib' => $totalModalWajib > 0 ? $totalModalWajib : null,
            'shu' => $totalShu > 0 ? $totalShu : null,
            'cadangan' => $totalCadangan > 0 ? $totalCadangan : null,
            'hibah' => $totalHibah > 0 ? $totalHibah : null,
            'oci' => $totalOci > 0 ? $totalOci : null,
        ];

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
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Header row styling (row 4)
        $sheet->getStyle('A4:G4')->applyFromArray([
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
        $sheet->getStyle('G4')->applyFromArray([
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
                $sheet->mergeCells('A1:G1');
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
                    $sheet->mergeCells('A2:G2');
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
                $sheet->setCellValue('A3', 'Periode: ' . $startDateFormatted . ' s/d ' . $endDateFormatted);
                $sheet->mergeCells('A3:G3');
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

                    $rowStyle = $sheet->getStyle("A{$currentRow}:G{$currentRow}");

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
                            $sheet->mergeCells("A{$currentRow}:G{$currentRow}");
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
