<?php

namespace App\Exports;

use App\Models\LoanSchedule;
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

class LoanScheduleExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with([
                'cooperative',
                'loan.member',
            ])->orderBy('due_date');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = LoanSchedule::query()
                ->with(['cooperative', 'loan.member'])
                ->orderBy('due_date');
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
            'Koperasi',
            'ID Pinjaman',
            'Anggota',
            'Angsuran Ke',
            'Jatuh Tempo',
            'Pokok',
            'Bunga',
            'Total Angsuran',
            'Sudah Dibayar',
            'Sisa',
            'Status',
            'Tanggal Bayar',
            'Denda',
            'Denda Dibayar',
            'Sisa Denda',
        ];
    }

    public function map($schedule): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $schedule->cooperative?->name ?? '',
            $schedule->loan?->loan_number ?? '',
            $schedule->loan?->member?->full_name ?? '',
            $schedule->installment_number ? "Angsuran ke-{$schedule->installment_number}" : '',
            $schedule->due_date ? Carbon::parse($schedule->due_date)->format('d/m/Y') : '',
            (float) ($schedule->principal_amount ?? 0),
            (float) ($schedule->interest_amount ?? 0),
            (float) ($schedule->total_amount ?? 0),
            (float) ($schedule->paid_amount ?? 0),
            (float) ($schedule->remaining_amount ?? 0),
            $this->statusLabel((string) ($schedule->status ?? '')),
            $schedule->paid_date ? Carbon::parse($schedule->paid_date)->format('d/m/Y') : '',
            (float) ($schedule->penalty_fee ?? 0),
            (float) ($schedule->penalty_paid ?? 0),
            (float) ($schedule->penalty_remaining ?? 0),
        ];
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Belum Lunas',
            'paid' => 'Sudah Lunas',
            'overdue' => 'Terlambat',
            'partial' => 'Sebagian',
            default => $status,
        };
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 22,
            'C' => 18,
            'D' => 28,
            'E' => 16,
            'F' => 16,
            'G' => 14,
            'H' => 14,
            'I' => 16,
            'J' => 16,
            'K' => 14,
            'L' => 14,
            'M' => 16,
            'N' => 14,
            'O' => 14,
            'P' => 14,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');

        $sheet->setCellValue('A1', 'LAPORAN JADWAL ANGSURAN');
        $sheet->mergeCells('A1:P1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:P2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(25);

        $sheet->setCellValue('A3', $exportDate);
        $sheet->mergeCells('A3:P3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 12],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(4)->setRowHeight(10);

        $sheet->getStyle('A5:P5')->applyFromArray([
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
        $sheet->getRowDimension(5)->setRowHeight(25);

        $dataStartRow = 6;
        $all = $this->collection();
        $lastRow = $all->count() + 5;

        if ($lastRow >= $dataStartRow) {
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:P{$row}")->applyFromArray([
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
            }

            $currencyRange = "G{$dataStartRow}:K{$lastRow}";
            $sheet->getStyle($currencyRange)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
            $sheet->getStyle($currencyRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $penaltyRange = "N{$dataStartRow}:P{$lastRow}";
            $sheet->getStyle($penaltyRange)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
            $sheet->getStyle($penaltyRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$dataStartRow}:A{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'Total: '.$all->count().' Jadwal');
            $sheet->mergeCells("C{$totalRow}:P{$totalRow}");
            $sheet->getStyle("C{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$totalRow}:P{$totalRow}")->applyFromArray([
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
        }

        return [];
    }

    public function title(): string
    {
        return 'LoanSchedules';
    }
}
