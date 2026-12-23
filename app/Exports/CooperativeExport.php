<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsExcelIdentifier;
use App\Models\Cooperative;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CooperativeExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithCustomValueBinder, WithHeadings, WithMapping, WithStyles, WithTitle
{
    use FormatsExcelIdentifier;

    /**
     * @return array<int, string>
     */
    protected function textColumns(): array
    {
        return ['C', 'D', 'H'];
    }

    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with('village.district');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = Cooperative::with('village.district')->orderBy('name');
        }
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection(): Collection
    {
        if ($this->query instanceof Builder) {
            return $this->query->get();
        }

        return $this->query ?? collect();
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Koperasi',
            'NIK',
            'Nomor Badan Hukum',
            'Kecamatan',
            'Desa/Kelurahan',
            'Alamat',
            'Nomor Telepon',
            'Email',
            'Tanggal Berdiri',
            'Status',
        ];
    }

    public function map($cooperative): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $cooperative->name ?? '',
            $this->asExcelText($cooperative->nik),
            $cooperative->legal_number ?? '',
            $cooperative->village?->district?->name ?? '',
            $cooperative->village?->name ?? '',
            $cooperative->address ?? '',
            $this->asExcelText($cooperative->phone),
            $cooperative->email ?? '',
            $cooperative->established_date ? Carbon::parse($cooperative->established_date)->format('d/m/Y') : '',
            $this->getStatusLabel($cooperative->status ?? ''),
        ];
    }

    protected function getStatusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'Aktif',
            'inactive' => 'Nonaktif',
            'suspended' => 'Ditangguhkan',
            default => $status,
        };
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,   // No
            'B' => 35,  // Nama Koperasi
            'C' => 18,  // NIK
            'D' => 20,  // Nomor Badan Hukum
            'E' => 25,  // Kecamatan
            'F' => 25,  // Desa/Kelurahan
            'G' => 40,  // Alamat
            'H' => 18,  // Nomor Telepon
            'I' => 30,  // Email
            'J' => 18,  // Tanggal Berdiri
            'K' => 15,  // Status
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Add header rows
        // Row 1: Title "DATA KOPERASI"
        $sheet->setCellValue('A1', 'DATA KOPERASI');
        $sheet->mergeCells('A1:K1');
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

        // Row 2: Export date
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');
        $sheet->setCellValue('A2', $exportDate);
        $sheet->mergeCells('A2:K2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => [
                'size' => 12,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        // Row 3: Empty (spacing)
        $sheet->getRowDimension(3)->setRowHeight(10);

        // Row 4: Empty (spacing)
        $sheet->getRowDimension(4)->setRowHeight(10);

        // Row 5: Column headers - Background merah dengan teks putih
        $sheet->getStyle('A5:K5')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'], // Red-600 (sesuai tema aplikasi)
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

        // Set row height untuk header
        $sheet->getRowDimension(5)->setRowHeight(25);

        // Data rows styling (starting from row 6)
        $dataStartRow = 6;
        $allCooperatives = $this->collection();
        $lastRow = $allCooperatives->count() + 5; // +5 because data starts at row 5

        if ($lastRow >= $dataStartRow) {
            // Alternating row colors
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 == 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:K{$row}")->applyFromArray([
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
                ]);

                // Center align untuk kolom No
                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // Center align untuk kolom Status
                $sheet->getStyle("K{$row}:K{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // Left align untuk kolom teks
                $sheet->getStyle("B{$row}:J{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
        }

        // Total row (menampilkan jumlah data)
        if ($lastRow >= $dataStartRow) {
            $totalRow = $lastRow + 1;

            // Set empty cells
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", '');
            $sheet->setCellValue("D{$totalRow}", '');
            $sheet->setCellValue("E{$totalRow}", '');
            $sheet->setCellValue("F{$totalRow}", '');
            $sheet->setCellValue("G{$totalRow}", '');
            $sheet->setCellValue("H{$totalRow}", '');
            $sheet->setCellValue("I{$totalRow}", '');
            $sheet->setCellValue("J{$totalRow}", '');
            $sheet->setCellValue("K{$totalRow}", 'Total: '.$allCooperatives->count().' Koperasi');

            // Set alignment untuk kolom TOTAL
            $sheet->getStyle("K{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Total row styling
            $sheet->getStyle("A{$totalRow}:K{$totalRow}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'size' => 11,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
                'borders' => [
                    'top' => [
                        'borderStyle' => Border::BORDER_DOUBLE,
                        'color' => ['rgb' => '000000'],
                    ],
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        // NIK & telepon sebagai teks agar tidak jadi notasi ilmiah (3,60301E+12)
        $sheet->getStyle('C:C')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('H:H')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        return [];
    }

    public function title(): string
    {
        return 'Data Koperasi';
    }
}
