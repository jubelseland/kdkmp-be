<?php

namespace App\Exports;

use App\Services\FinancialReportService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TrialBalanceExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $cooperativeId;
    protected string $reportDate;
    protected array $trialBalanceData;

    public function __construct(int $cooperativeId, string $reportDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->reportDate = $reportDate;

        $service = new FinancialReportService();
        $this->trialBalanceData = $service->getTrialBalance($cooperativeId, $reportDate);
    }

    public function collection()
    {
        return collect($this->trialBalanceData['accounts']);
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

        return [
            $rowNumber,
            $account['account_code'],
            $account['account_name'],
            $account['debit'] ?: '-',
            $account['credit'] ?: '-',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Header styling
        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
        ]);

        // Auto-size columns
        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Add total row
        $lastRow = count($this->trialBalanceData['accounts']) + 2;
        $sheet->setCellValue("A{$lastRow}", '');
        $sheet->setCellValue("B{$lastRow}", '');
        $sheet->setCellValue("C{$lastRow}", 'TOTAL');
        $sheet->setCellValue("D{$lastRow}", $this->trialBalanceData['total_debit']);
        $sheet->setCellValue("E{$lastRow}", $this->trialBalanceData['total_credit']);

        // Total row styling
        $sheet->getStyle("A{$lastRow}:E{$lastRow}")->applyFromArray([
            'font' => [
                'bold' => true,
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F1F5F9'],
            ],
        ]);

        // Number format for debit/credit columns
        $dataRows = 'D2:E' . ($lastRow - 1);
        $sheet->getStyle($dataRows)->getNumberFormat()
            ->setFormatCode('#,##0');

        // Number format for total row
        $sheet->getStyle("D{$lastRow}:E{$lastRow}")->getNumberFormat()
            ->setFormatCode('#,##0');

        // Center align No column
        $sheet->getStyle('A2:A' . ($lastRow - 1))->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        return [];
    }

    public function title(): string
    {
        return 'Neraca Saldo';
    }
}

