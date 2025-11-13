<?php

namespace App\Exports;

use App\Services\FinancialReportService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BalanceSheetExport implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    protected int $cooperativeId;
    protected string $reportDate;
    protected array $balanceSheetData;

    public function __construct(int $cooperativeId, string $reportDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->reportDate = $reportDate;

        $service = new FinancialReportService();
        $this->balanceSheetData = $service->getBalanceSheet($cooperativeId, $reportDate);
    }

    public function collection()
    {
        $rows = [];

        // ASET
        $rows[] = ['*ASET', '', ''];
        foreach ($this->balanceSheetData['current_assets'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['balance']];
        }
        foreach ($this->balanceSheetData['fixed_assets'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['balance']];
        }
        $rows[] = ['', 'Total Aset', $this->balanceSheetData['total_assets']];
        $rows[] = ['', '', ''];

        // LIABILITAS
        $rows[] = ['*LIABILITAS', '', ''];
        foreach ($this->balanceSheetData['current_liabilities'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['balance']];
        }
        foreach ($this->balanceSheetData['long_term_liabilities'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['balance']];
        }
        $rows[] = ['', 'Total Liabilitas', $this->balanceSheetData['total_liabilities']];
        $rows[] = ['', '', ''];

        // EKUITAS
        $rows[] = ['*EKUITAS', '', ''];
        foreach ($this->balanceSheetData['equity'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['balance']];
        }
        $rows[] = ['', 'Total Ekuitas', $this->balanceSheetData['total_equity']];
        $rows[] = ['', 'Total Liabilitas dan Ekuitas', $this->balanceSheetData['total_liabilities_and_equity']];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Kode Akun',
            'Nama Akun',
            'Jumlah',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Header styling
        $sheet->getStyle('A1:C1')->applyFromArray([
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
        foreach (range('A', 'C') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Number format for amount column
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('C2:C' . $lastRow)->getNumberFormat()
            ->setFormatCode('#,##0');

        return [];
    }

    public function title(): string
    {
        return 'Laporan Posisi Keuangan';
    }
}

