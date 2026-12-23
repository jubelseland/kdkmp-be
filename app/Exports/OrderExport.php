<?php

namespace App\Exports;

use App\Models\Order;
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

class OrderExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with([
                'cooperative',
                'member',
                'courier',
                'paymentMethod',
            ])->orderByDesc('created_at');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = Order::query()
                ->with(['cooperative', 'member', 'user', 'courier', 'paymentMethod'])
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
            'No. Pesanan',
            'No. Resi',
            'Anggota',
            'Pengiriman',
            'Subtotal',
            'Diskon',
            'Ongkir',
            'Biaya Admin',
            'Total',
            'Status',
            'Metode Pembayaran',
            'Driver',
            'Tanggal Pesan',
        ];
    }

    public function map($order): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $order->cooperative?->name ?? '',
            $order->order_number ?? '',
            $order->tracking_number ?? '',
            $order->customer_name ?? '',
            $this->deliveryTypeLabel((string) ($order->delivery_type ?? '')),
            (float) ($order->subtotal ?? 0),
            (float) ($order->discount ?? 0),
            (float) ($order->delivery_fee ?? 0),
            (float) ($order->admin_fee ?? 0),
            (float) ($order->total_amount ?? 0),
            $this->statusLabel((string) ($order->status ?? '')),
            $order->paymentMethod?->name ?? '',
            $order->courier?->name ?? '',
            $order->order_date ? Carbon::parse($order->order_date)->format('d/m/Y H:i') : '',
        ];
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            'confirmed' => 'Dikonfirmasi',
            'processed' => 'Diproses',
            'on_delivery' => 'Dikirim',
            'delivered' => 'Terkirim',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => $status,
        };
    }

    protected function deliveryTypeLabel(string $type): string
    {
        return match ($type) {
            'pickup' => 'Pickup',
            'delivery' => 'Delivery',
            default => $type,
        };
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 22,
            'C' => 18,
            'D' => 18,
            'E' => 28,
            'F' => 14,
            'G' => 14,
            'H' => 14,
            'I' => 14,
            'J' => 14,
            'K' => 14,
            'L' => 16,
            'M' => 22,
            'N' => 18,
            'O' => 18,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');

        $sheet->setCellValue('A1', 'LAPORAN PESANAN');
        $sheet->mergeCells('A1:O1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:O2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(25);

        $sheet->setCellValue('A3', $exportDate);
        $sheet->mergeCells('A3:O3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 12],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(4)->setRowHeight(10);

        $sheet->getStyle('A5:O5')->applyFromArray([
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
                $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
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
            // Note: Excel will render separators based on the viewer's locale settings.
            $sheet->getStyle($currencyRange)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
            $sheet->getStyle($currencyRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$dataStartRow}:A{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'Total: '.$all->count().' Pesanan');
            $sheet->mergeCells("C{$totalRow}:O{$totalRow}");
            $sheet->getStyle("C{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$totalRow}:O{$totalRow}")->applyFromArray([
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
        return 'Orders';
    }
}
