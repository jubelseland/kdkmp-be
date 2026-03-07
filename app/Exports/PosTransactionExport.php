<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Models\PosTransaction;
use Carbon\Carbon;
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

class PosTransactionExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths, WithCustomStartCell
{
    protected ?int $cooperativeId;

    protected ?string $status;

    protected ?string $startDate;

    protected ?string $endDate;

    protected ?Cooperative $cooperative = null;

    protected int $rowNumber = 0;

    public function __construct(?int $cooperativeId = null, ?string $status = null, ?string $startDate = null, ?string $endDate = null)
    {
        $this->cooperativeId = $cooperativeId;
        $this->status = $status;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->cooperative = $cooperativeId ? Cooperative::find($cooperativeId) : null;
    }

    public function startCell(): string
    {
        return 'A5';
    }

    public function collection(): Collection
    {
        return PosTransaction::query()
            ->with(['store', 'cashier', 'member', 'paymentMethod'])
            ->when($this->cooperativeId, fn($query) => $query->where('cooperative_id', $this->cooperativeId))
            ->when($this->status, fn($query) => $query->where('status', $this->status))
            ->when($this->startDate, fn($query) => $query->whereDate('transaction_date', '>=', $this->startDate))
            ->when($this->endDate, fn($query) => $query->whereDate('transaction_date', '<=', $this->endDate))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->get();
    }

    public function headings(): array
    {
        return [
            'No',
            'No. Transaksi',
            'Tanggal',
            'Toko',
            'Kasir',
            'Nama Pelanggan',
            'No. Anggota',
            'Metode Pembayaran',
            'Status',
            'Total',
        ];
    }

    public function map($row): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $row->transaction_number ?? '-',
            $row->transaction_date ? Carbon::parse($row->transaction_date)->format('d/m/Y') : '-',
            $row->store?->name ?? '-',
            $row->cashier?->name ?? '-',
            $row->customer_name ?? '-',
            $row->member?->member_number ?? '-',
            $row->paymentMethod?->name ?? '-',
            $this->formatStatus($row->status),
            (float) ($row->total_amount ?? 0),
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,
            'B' => 22,
            'C' => 14,
            'D' => 24,
            'E' => 22,
            'F' => 28,
            'G' => 16,
            'H' => 22,
            'I' => 16,
            'J' => 18,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';
        $periodText = $this->getPeriodText();

        $sheet->setCellValue('A1', 'LAPORAN TRANSAKSI POS');
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A3', $periodText);
        $sheet->mergeCells('A3:J3');

        $sheet->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('A2:J2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('A3:J3')->applyFromArray([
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

        $sheet->getStyle('A5:J5')->applyFromArray([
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

        $records = $this->collection();
        $dataStartRow = 6;
        $lastRow = $records->count() + 5;

        if ($lastRow >= $dataStartRow) {
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:J{$row}")->applyFromArray([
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
                $sheet->getStyle("B{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode('#,##0');
            }

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", 'Total Omzet');
            $sheet->mergeCells("A{$totalRow}:I{$totalRow}");
            $sheet->setCellValue("J{$totalRow}", (float) $records->sum('total_amount'));

            $sheet->getStyle("A{$totalRow}:J{$totalRow}")->applyFromArray([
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
            $sheet->getStyle("J{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        }

        return [];
    }

    public function title(): string
    {
        return 'Transaksi POS';
    }

    protected function formatStatus(?string $status): string
    {
        return match ($status) {
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'refunded' => 'Dikembalikan',
            default => (string) $status,
        };
    }

    protected function getPeriodText(): string
    {
        if ($this->startDate && $this->endDate) {
            return 'Periode: ' . Carbon::parse($this->startDate)->format('d/m/Y') . ' - ' . Carbon::parse($this->endDate)->format('d/m/Y');
        }

        return 'Periode: Semua Data';
    }
}
