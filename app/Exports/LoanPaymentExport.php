<?php

namespace App\Exports;

use App\Models\LoanPayment;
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

class LoanPaymentExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with([
                'cooperative',
                'loan.member',
                'loanSchedule',
                'paymentMethod',
                'processedBy',
            ])->orderByDesc('created_at');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = LoanPayment::query()
                ->with(['cooperative', 'loan.member', 'loanSchedule', 'paymentMethod', 'processedBy'])
                ->orderByDesc('created_at');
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
            'No. Referensi',
            'ID Pinjaman',
            'Anggota',
            'Angsuran Ke',
            'Metode Pembayaran',
            'Total Pembayaran',
            'Pokok',
            'Bunga',
            'Denda',
            'Tanggal Pembayaran',
            'Status',
            'Catatan',
            'Diproses Oleh',
            'Tanggal Diproses',
        ];
    }

    public function map($payment): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $payment->cooperative?->name ?? '',
            $payment->reference_number ?? '',
            $payment->loan?->loan_number ?? '',
            $payment->loan?->member?->full_name ?? '',
            $payment->loanSchedule?->installment_number ? 'Angsuran ke-'.$payment->loanSchedule->installment_number : '',
            $payment->paymentMethod?->name ?? '',
            (float) ($payment->amount ?? 0),
            (float) ($payment->principal_payment ?? 0),
            (float) ($payment->interest_payment ?? 0),
            (float) ($payment->late_fee_payment ?? 0),
            $payment->payment_date ? Carbon::parse($payment->payment_date)->format('d/m/Y') : '',
            $this->statusLabel((string) ($payment->status ?? '')),
            $payment->notes ?? '',
            $payment->processedBy?->name ?? '',
            $payment->processed_at ? Carbon::parse($payment->processed_at)->format('d/m/Y H:i') : '',
        ];
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
            default => $status,
        };
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 22,
            'C' => 20,
            'D' => 18,
            'E' => 28,
            'F' => 16,
            'G' => 20,
            'H' => 16,
            'I' => 14,
            'J' => 14,
            'K' => 14,
            'L' => 18,
            'M' => 14,
            'N' => 30,
            'O' => 20,
            'P' => 18,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');

        $sheet->setCellValue('A1', 'LAPORAN PEMBAYARAN PINJAMAN');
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

            $currencyRange = "H{$dataStartRow}:K{$lastRow}";
            $sheet->getStyle($currencyRange)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
            $sheet->getStyle($currencyRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$dataStartRow}:A{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'Total: '.$all->count().' Pembayaran');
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
        return 'LoanPayments';
    }
}
