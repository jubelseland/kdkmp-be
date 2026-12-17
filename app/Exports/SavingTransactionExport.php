<?php

namespace App\Exports;

use App\Models\SavingTransaction;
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

class SavingTransactionExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with([
                'cooperative',
                'savingAccount.member',
                'savingAccount.savingType',
                'paymentMethod',
                'processedBy',
            ])->orderByDesc('created_at');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = SavingTransaction::query()
                ->with([
                    'cooperative',
                    'savingAccount.member',
                    'savingAccount.savingType',
                    'paymentMethod',
                    'processedBy',
                ])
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
            'Nama Koperasi',
            'Nomor Referensi',
            'Nama Anggota',
            'Jenis Simpanan',
            'No. Rekening',
            'Jenis Transaksi',
            'Jumlah',
            'Saldo Sebelum',
            'Saldo Sesudah',
            'Metode Pembayaran',
            'Status Konfirmasi',
            'Alasan Penolakan',
            'Deskripsi',
            'Diproses Oleh',
            'Tanggal Transaksi',
        ];
    }

    public function map($transaction): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $transaction->cooperative?->name ?? '',
            $transaction->reference_number ?? '',
            $transaction->savingAccount?->member?->full_name ?? '',
            $transaction->savingAccount?->savingType?->name ?? '',
            $transaction->savingAccount?->account_number ?? '',
            $this->getTransactionTypeLabel((string) ($transaction->transaction_type ?? '')),
            $this->numericValue($transaction->amount),
            $this->numericValue($transaction->balance_before),
            $this->numericValue($transaction->balance_after),
            $transaction->paymentMethod?->name ?? '',
            $this->getConfirmationStatusLabel((string) ($transaction->confirmation_status ?? '')),
            $transaction->rejection_reason ?? '',
            $transaction->description ?? '',
            $transaction->processedBy?->name ?? '',
            $transaction->transaction_date ? Carbon::parse($transaction->transaction_date)->format('d/m/Y') : '',
        ];
    }

    protected function numericValue(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    protected function getTransactionTypeLabel(string $type): string
    {
        return match ($type) {
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            'sukarela' => 'Simpanan Sukarela',
            'penarikan' => 'Penarikan',
            'jasa' => 'Jasa Simpanan',
            default => $type,
        };
    }

    protected function getConfirmationStatusLabel(string $status): string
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
            'A' => 8,  // No
            'B' => 24, // Koperasi
            'C' => 20, // Ref
            'D' => 30, // Anggota
            'E' => 22, // Jenis Simpanan
            'F' => 18, // Rekening
            'G' => 18, // Jenis Transaksi
            'H' => 16, // Jumlah
            'I' => 16, // Saldo sebelum
            'J' => 16, // Saldo sesudah
            'K' => 20, // Metode
            'L' => 18, // Status
            'M' => 30, // Alasan
            'N' => 30, // Deskripsi
            'O' => 22, // Diproses oleh
            'P' => 18, // Tanggal
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');

        $sheet->setCellValue('A1', 'LAPORAN TRANSAKSI SIMPANAN');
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

                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("B{$row}:P{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }

            // Format nominal columns (Jumlah, Saldo Sebelum, Saldo Sesudah) as currency "Rp" with 2 decimals
            // Note: Excel will render separators based on the viewer's locale settings.
            $currencyRange = "H{$dataStartRow}:J{$lastRow}";
            $sheet->getStyle($currencyRange)
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
            $sheet->getStyle($currencyRange)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $totalRow = $lastRow + 1;
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'Total: '.$all->count().' Transaksi');
            $sheet->mergeCells("C{$totalRow}:P{$totalRow}");

            $sheet->getStyle("C{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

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
        return 'Transaksi Simpanan';
    }
}
