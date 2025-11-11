<?php

namespace App\Exports;

use App\Services\FinancialReportService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IncomeStatementExport implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    protected int $cooperativeId;
    protected string $startDate;
    protected string $endDate;
    protected array $incomeStatementData;

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;

        $service = new FinancialReportService();
        $this->incomeStatementData = $service->getIncomeStatement($cooperativeId, $startDate, $endDate);
    }

    public function collection()
    {
        $rows = [];

        // PENDAPATAN
        $rows[] = ['PENDAPATAN', '', ''];
        foreach ($this->incomeStatementData['revenues'] as $category => $items) {
            $rows[] = ['*' . $category, '', ''];
            foreach ($items as $item) {
                $rows[] = [$item['code'], $item['name'], $item['amount']];
            }
        }
        $totalRevenue = collect($this->incomeStatementData['revenues'])->flatten(1)->sum('amount');
        $rows[] = ['', 'Total Pendapatan', $totalRevenue];
        $rows[] = ['', '', ''];

        // HPP
        if (count($this->incomeStatementData['cogs']) > 0) {
            $rows[] = ['HARGA POKOK PENJUALAN', '', ''];
            foreach ($this->incomeStatementData['cogs'] as $item) {
                $rows[] = [$item['code'], $item['name'], $item['amount']];
            }
            $rows[] = ['', 'Laba Kotor', $this->incomeStatementData['gross_profit']];
            $rows[] = ['', '', ''];
        }

        // BEBAN
        $rows[] = ['BEBAN', '', ''];
        foreach ($this->incomeStatementData['expenses'] as $item) {
            $rows[] = [$item['code'], $item['name'], $item['amount']];
        }
        $totalExpenses = collect($this->incomeStatementData['expenses'])->sum('amount');
        $rows[] = ['', 'Total Beban', $totalExpenses];
        $rows[] = ['', '', ''];

        // PENDAPATAN/BEBAN LAIN-LAIN
        if (count($this->incomeStatementData['other_income']) > 0 || count($this->incomeStatementData['other_expenses']) > 0) {
            $rows[] = ['PENDAPATAN/BEBAN LAIN-LAIN', '', ''];
            foreach ($this->incomeStatementData['other_income'] as $item) {
                $rows[] = [$item['code'], $item['name'], $item['amount']];
            }
            foreach ($this->incomeStatementData['other_expenses'] as $item) {
                $rows[] = [$item['code'], $item['name'], $item['amount']];
            }
            $rows[] = ['', '', ''];
        }

        // SUMMARY
        $rows[] = ['', 'LABA BERSIH SEBELUM PAJAK', $this->incomeStatementData['income_before_tax']];
        $rows[] = ['', 'PAJAK BADAN (0,5% dari Omset)', $this->incomeStatementData['tax']];
        $rows[] = ['', 'LABA BERSIH SETELAH PAJAK', $this->incomeStatementData['net_income']];
        $rows[] = ['', 'Penghasilan Komprehensif Lain', $this->incomeStatementData['other_comprehensive_income']];
        $rows[] = ['', 'PENGHASILAN KOMPREHENSIF (SHU)', $this->incomeStatementData['comprehensive_income']];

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
        return 'Laporan SHU';
    }
}

