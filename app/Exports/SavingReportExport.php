<?php

namespace App\Exports;

use App\Filament\Pages\SavingReport;
use App\Models\Member;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SavingReportExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected Builder|Collection|null $query;

    protected int $rowNumber = 0;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query;
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = Member::query();
        }
    }

    public function startCell(): string
    {
        return 'A5';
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
            'Nama Anggota',
            'No. Anggota',
            'NIK',
            'Status',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'Simpanan Sukarela',
            'Total Simpanan',
        ];
    }

    public function map($row): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $row->full_name ?? '',
            $row->member_number ?? '',
            $this->maskNik($row->nik),
            SavingReport::STATUS_LABELS[$row->membership_status] ?? $row->membership_status,
            (float) ($row->simpanan_pokok ?? 0),
            (float) ($row->simpanan_wajib ?? 0),
            (float) ($row->simpanan_sukarela ?? 0),
            (float) ($row->total_simpanan ?? 0),
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,
            'B' => 32,
            'C' => 20,
            'D' => 22,
            'E' => 16,
            'F' => 20,
            'G' => 20,
            'H' => 20,
            'I' => 20,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d/m/Y H:i:s');

        $sheet->setCellValue('A1', 'LAPORAN SIMPANAN ANGGOTA');
        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:I2');
        $sheet->setCellValue('A3', $exportDate);
        $sheet->mergeCells('A3:I3');

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('A2:I2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('A3:I3')->applyFromArray([
            'font' => ['size' => 12],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(4)->setRowHeight(8);

        $sheet->getStyle('A5:I5')->applyFromArray([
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
        $sheet->getRowDimension(5)->setRowHeight(24);

        $rows = $this->collection();
        $dataStartRow = 6;
        $lastRow = $rows->count() + 5;

        if ($lastRow >= $dataStartRow) {
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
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

                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("B{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle("F{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("F{$row}:I{$row}")->getNumberFormat()->setFormatCode('#,##0');
            }

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", 'Total Saldo Simpanan');
            $sheet->mergeCells("A{$totalRow}:H{$totalRow}");
            $sheet->setCellValue("I{$totalRow}", (float) $rows->sum(fn ($item) => (float) ($item->total_simpanan ?? 0)));

            $sheet->getStyle("A{$totalRow}:I{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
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
            $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("I{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("I{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        }

        return [];
    }

    public function title(): string
    {
        return 'Laporan Simpanan';
    }

    protected function maskNik(mixed $nik): string
    {
        if ($nik === null || $nik === '') {
            return '';
        }

        $raw = (string) $nik;
        if (preg_match('/^([0-9])\.([0-9]+)E\+([0-9]+)$/i', $raw, $matches)) {
            $intPart = $matches[1];
            $fraction = $matches[2];
            $exp = (int) $matches[3];
            $digits = $intPart.$fraction;
            $zerosToAdd = max(0, $exp - strlen($fraction));
            $raw = $digits.str_repeat('0', $zerosToAdd);
        }

        $digitsOnly = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digitsOnly) < 6) {
            return $digitsOnly;
        }

        $start = substr($digitsOnly, 0, 3);
        $end = substr($digitsOnly, -4);
        $masked = str_repeat('*', strlen($digitsOnly) - 7);

        return $start.$masked.$end;
    }
}
