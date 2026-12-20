<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Models\JournalEntryDetail;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class JournalEntryExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $startDate;

    protected string $endDate;

    protected ?string $journalType;

    protected ?string $status;

    protected ?Cooperative $cooperative = null;

    protected int $rowCount = 0;

    public function __construct(
        int $cooperativeId,
        string $startDate,
        string $endDate,
        ?string $journalType = null,
        ?string $status = null,
    ) {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->journalType = $journalType;
        $this->status = $status;
        $this->cooperative = Cooperative::find($cooperativeId);
    }

    public function startCell(): string
    {
        return 'A5';
    }

    public function collection(): Collection
    {
        $details = JournalEntryDetail::query()
            ->with(['journalEntry', 'chartOfAccount'])
            ->whereHas('journalEntry', function ($q) {
                $q->where('cooperative_id', $this->cooperativeId)
                    ->whereBetween('journal_date', [$this->startDate, $this->endDate]);

                if ($this->journalType) {
                    $q->where('journal_type', $this->journalType);
                }

                if ($this->status === 'reversed') {
                    $q->reversed();
                } elseif ($this->status) {
                    $q->where('status', $this->status)->whereNull('reversed_at');
                }
            })
            ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
            ->orderBy('journal_entries.journal_date', 'asc')
            ->orderBy('journal_entries.journal_number', 'asc')
            ->orderBy('journal_entry_details.order', 'asc')
            ->select('journal_entry_details.*')
            ->get();

        $this->rowCount = $details->count();

        $rowNumber = 0;

        return $details->map(function ($detail) use (&$rowNumber) {
            $rowNumber++;
            $je = $detail->journalEntry;
            $coa = $detail->chartOfAccount;

            return [
                $rowNumber,
                $je->journal_number ?? '',
                $je->journal_date ? Carbon::parse($je->journal_date)->format('d/m/Y') : '',
                match ($je->journal_type ?? '') {
                    'general' => 'Jurnal Umum',
                    'auto' => 'Jurnal Otomatis',
                    'adjusting' => 'Jurnal Penyesuaian',
                    'closing' => 'Jurnal Penutup',
                    'opening_balance' => 'Saldo Awal',
                    default => $je->journal_type ?? '',
                },
                match ($je?->display_status ?? '') {
                    'draft' => 'Draft',
                    'posted' => 'Posted',
                    'reversed' => 'Reversed',
                    default => $je?->display_status ?? '',
                },
                $je->description ?? '',
                $coa->code ?? '',
                $coa->name ?? '',
                $detail->description ?? '',
                (float) $detail->debit_amount,
                (float) $detail->credit_amount,
            ];
        });
    }

    public function headings(): array
    {
        return [
            'No',
            'No. Jurnal',
            'Tanggal',
            'Tipe Jurnal',
            'Status',
            'Keterangan Jurnal',
            'Kode Akun',
            'Nama Akun',
            'Keterangan Detail',
            'Debit',
            'Kredit',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 22,
            'C' => 14,
            'D' => 22,
            'E' => 12,
            'F' => 40,
            'G' => 12,
            'H' => 35,
            'I' => 35,
            'J' => 18,
            'K' => 18,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';
        $periodText = 'Periode: '.Carbon::parse($this->startDate)->format('d/m/Y').' - '.Carbon::parse($this->endDate)->format('d/m/Y');
        $lastCol = 'K';

        // Row 1: Title
        $sheet->setCellValue('A1', 'JURNAL UMUM');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Row 2: Cooperative name
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(25);

        // Row 3: Period
        $sheet->setCellValue('A3', $periodText);
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 12],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);

        // Row 4: Empty spacing
        $sheet->getRowDimension(4)->setRowHeight(10);

        // Row 5: Column headers
        $sheet->getStyle("A5:{$lastCol}5")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(25);

        // Data rows
        $dataStartRow = 6;
        $lastRow = $this->rowCount + 5;

        if ($lastRow >= $dataStartRow) {
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E5E7EB']],
                    ],
                ]);
            }

            // Number format for Debit & Kredit columns
            $sheet->getStyle("J{$dataStartRow}:K{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

            // Center align: No, No. Jurnal, Tanggal, Tipe, Status
            $sheet->getStyle("A{$dataStartRow}:E{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_TOP);

            // Left align: text columns
            $sheet->getStyle("F{$dataStartRow}:I{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_TOP);

            // Right align: Debit & Kredit
            $sheet->getStyle("J{$dataStartRow}:K{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                ->setVertical(Alignment::VERTICAL_TOP);
        }

        // Total row
        if ($lastRow >= $dataStartRow) {
            $totalRow = $lastRow + 1;

            $sheet->setCellValue("I{$totalRow}", 'TOTAL');
            $sheet->setCellValue("J{$totalRow}", "=SUM(J{$dataStartRow}:J{$lastRow})");
            $sheet->setCellValue("K{$totalRow}", "=SUM(K{$dataStartRow}:K{$lastRow})");

            $sheet->getStyle("I{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '000000']],
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                ],
            ]);

            $sheet->getStyle("J{$totalRow}:K{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("J{$totalRow}:K{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        return [];
    }

    public function title(): string
    {
        return 'Jurnal Umum';
    }
}
