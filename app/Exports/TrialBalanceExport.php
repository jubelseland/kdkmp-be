<?php

namespace App\Exports;

use App\Models\Cooperative;
use App\Models\ChartOfAccount;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class TrialBalanceExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths, WithCustomStartCell
{
    protected int $cooperativeId;
    protected string $reportDate;
    protected array $trialBalanceData;
    protected ?Cooperative $cooperative = null;
    protected FinancialReportService $service;

    public function __construct(int $cooperativeId, string $reportDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->reportDate = $reportDate;
        $this->cooperative = Cooperative::find($cooperativeId);
        $this->service = new FinancialReportService();

        // Get trial balance data (for totals)
        $this->trialBalanceData = $this->service->getTrialBalance($cooperativeId, $reportDate);
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection()
    {
        $date = Carbon::parse($this->reportDate);

        // Get all active accounts (COA sekarang global, tidak ada cooperative_id)
        $accounts = ChartOfAccount::where('is_active', true)
            ->orderBy('code')
            ->get();

        $allAccounts = [];

        foreach ($accounts as $account) {
            // Get account balance using reflection to access protected method
            $balance = $this->getAccountBalanceForExport($account->id, $date);

            // Calculate balance based on normal balance
            $debitAmount = 0;
            $creditAmount = 0;

            if ($account->normal_balance === 'debit') {
                // Normal balance debit: debit - credit
                $netBalance = $balance['debit'] - $balance['credit'];
                if ($netBalance > 0.01) {
                    $debitAmount = $netBalance;
                } elseif ($netBalance < -0.01) {
                    $creditAmount = abs($netBalance);
                }
            } else {
                // Normal balance credit: credit - debit
                $netBalance = $balance['credit'] - $balance['debit'];
                if ($netBalance > 0.01) {
                    $creditAmount = $netBalance;
                } elseif ($netBalance < -0.01) {
                    $debitAmount = abs($netBalance);
                }
            }

            // Include all accounts, even with zero balance
            $allAccounts[] = [
                'account_code' => $account->code,
                'account_name' => $account->name,
                'account_type' => $account->account_type,
                'normal_balance' => $account->normal_balance,
                'category' => $account->category,
                'debit' => $debitAmount,
                'credit' => $creditAmount,
            ];
        }

        return collect($allAccounts);
    }

    /**
     * Get account balance for export (helper method)
     * 
     * @param int $accountId
     * @param Carbon $date
     * @return array ['debit' => float, 'credit' => float]
     */
    protected function getAccountBalanceForExport(int $accountId, Carbon $date): array
    {
        $balance = \App\Models\JournalEntryDetail::whereHas('journalEntry', function ($query) use ($date) {
            $query->where('cooperative_id', $this->cooperativeId)
                ->where('status', 'posted')
                ->where('journal_date', '<=', $date);
        })
            ->where('chart_of_account_id', $accountId)
            ->selectRaw('SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->first();

        return [
            'debit' => (float) ($balance->total_debit ?? 0),
            'credit' => (float) ($balance->total_credit ?? 0),
        ];
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Akun',
            'Nama Akun',
            'Debit',
            'Kredit',
        ];
    }

    public function map($account): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        // Return numeric values (not formatted) so Excel can format them
        return [
            $rowNumber,
            $account['account_code'],
            $account['account_name'],
            (float) $account['debit'],
            (float) $account['credit'],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,   // No
            'B' => 15,  // Kode Akun
            'C' => 50,  // Nama Akun
            'D' => 18,  // Debit
            'E' => 18,  // Kredit
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Get cooperative name
        $cooperativeName = $this->cooperative?->name ?? 'Koperasi';

        // Format period
        $periodText = 'Periode: ' . Carbon::parse($this->reportDate)->format('F Y');

        // Add header rows
        // Row 1: Title "NERACA SALDO"
        $sheet->setCellValue('A1', 'NERACA SALDO');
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
        // Get all accounts count from collection (includes all accounts, even with zero balance)
        $allAccounts = $this->collection();
        $lastRow = $allAccounts->count() + 5; // +5 because data starts at row 5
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

                // Center align untuk kolom No
                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            // Number format untuk kolom Debit dan Kredit
            $sheet->getStyle("D{$dataStartRow}:E{$lastRow}")->getNumberFormat()
                ->setFormatCode('#,##0');

            // Left align untuk kolom Nama Akun
            $sheet->getStyle("C{$dataStartRow}:C{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT);

            // Right align untuk kolom angka
            $sheet->getStyle("D{$dataStartRow}:E{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // Total row (jika ada data)
        if ($lastRow >= $dataStartRow) {
            $totalRow = $lastRow + 1;

            // Set empty cells
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'TOTAL');

            // Total calculations untuk kolom Debit dan Kredit
            $sheet->setCellValue("D{$totalRow}", "=SUM(D{$dataStartRow}:D{$lastRow})");
            $sheet->setCellValue("E{$totalRow}", "=SUM(E{$dataStartRow}:E{$lastRow})");

            // Set alignment untuk kolom TOTAL
            $sheet->getStyle("C{$totalRow}")->getAlignment()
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
            $sheet->getStyle("D{$totalRow}:E{$totalRow}")->getNumberFormat()
                ->setFormatCode('#,##0');

            // Right align untuk kolom total
            $sheet->getStyle("D{$totalRow}:E{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        return [];
    }

    public function title(): string
    {
        return 'Neraca Saldo';
    }
}
