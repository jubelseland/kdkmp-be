<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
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

class GeneralLedgerExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    protected int $cooperativeId;

    protected string $startDate;

    protected string $endDate;

    protected ?Cooperative $cooperative = null;

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->cooperative = Cooperative::find($cooperativeId);
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection(): Collection
    {
        // Calculate beginning balance date (day before start_date)
        $beginningDate = Carbon::parse($this->startDate)->subDay()->format('Y-m-d');

        $accounts = ChartOfAccount::query()
            ->forCooperative($this->cooperativeId)
            ->select([
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.normal_balance',
                // Beginning balance (before start_date)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as beginning_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as beginning_credit'),
                // Period transactions (within date range)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as period_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as period_credit'),
                // Total (beginning + period)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as total_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as total_credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $this->cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([
                $beginningDate, // beginning_debit
                $beginningDate, // beginning_credit
                $this->startDate,
                $this->endDate, // period_debit
                $this->startDate,
                $this->endDate, // period_credit
                $this->endDate, // total_debit
                $this->endDate, // total_credit
            ], 'select')
            ->get();

        return $accounts->map(function ($account) {
            // Calculate ending balance (total)
            $endingBalance = $account->normal_balance === 'debit'
                ? $account->total_debit - $account->total_credit
                : $account->total_credit - $account->total_debit;

            // Return numeric values (not formatted) so Excel can format them
            // Only 5 columns: Kode Akun, Nama Akun, Total Debit, Total Kredit, Saldo
            return [
                $account->code,
                $account->name,
                (float) $account->total_debit,
                (float) $account->total_credit,
                abs($endingBalance),
            ];
        });
    }

    public function headings(): array
    {
        return [
            'Kode Akun',
            'Nama Akun',
            'Total Debit',
            'Total Kredit',
            'Saldo',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 15,  // Kode Akun
            'B' => 40,  // Nama Akun
            'C' => 18,  // Total Debit
            'D' => 18,  // Total Kredit
            'E' => 18,  // Saldo
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Get cooperative name
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';

        // Format period
        $periodText = 'Periode: '.Carbon::parse($this->startDate)->format('d/m/Y').' - '.Carbon::parse($this->endDate)->format('d/m/Y');

        // Add header rows
        // Row 1: Title "Buku Besar"
        $sheet->setCellValue('A1', 'Buku Besar');
        $sheet->mergeCells('A1:E1');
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
        $sheet->mergeCells('A2:E2');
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

        // Row 3: Period
        $sheet->setCellValue('A3', $periodText);
        $sheet->mergeCells('A3:E3');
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

        // Row 5: Column headers - Background merah dengan teks putih
        $sheet->getStyle('A5:E5')->applyFromArray([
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
        $lastRow = $this->collection()->count() + 5; // +5 because data starts at row 5
        if ($lastRow >= $dataStartRow) {
            // Alternating row colors
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 == 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:E{$row}")->applyFromArray([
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

                // Center align untuk kolom Kode Akun
                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            // Number format untuk kolom uang (C, D, E)
            $sheet->getStyle("C{$dataStartRow}:E{$lastRow}")->getNumberFormat()
                ->setFormatCode('#,##0');

            // Left align untuk kolom Nama Akun
            $sheet->getStyle("B{$dataStartRow}:B{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT);

            // Right align untuk kolom angka
            $sheet->getStyle("C{$dataStartRow}:E{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // Total row (jika ada data)
        if ($lastRow >= $dataStartRow) {
            $totalRow = $lastRow + 1;

            // Set empty cells
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", 'TOTAL');

            // Total calculations untuk kolom Total Debit dan Total Kredit
            $sheet->setCellValue("C{$totalRow}", "=SUM(C{$dataStartRow}:C{$lastRow})");
            $sheet->setCellValue("D{$totalRow}", "=SUM(D{$dataStartRow}:D{$lastRow})");

            // Set alignment untuk kolom TOTAL
            $sheet->getStyle("B{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Total row styling
            $sheet->getStyle("A{$totalRow}:E{$totalRow}")->applyFromArray([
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

            // Number format untuk total
            $sheet->getStyle("C{$totalRow}:D{$totalRow}")->getNumberFormat()
                ->setFormatCode('#,##0');

            // Right align untuk kolom total
            $sheet->getStyle("C{$totalRow}:D{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        return [];
    }

    public function title(): string
    {
        return 'Buku Besar';
    }
}
