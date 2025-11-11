<?php

namespace App\Exports;

use App\Services\FinancialReportService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EquityStatementExport implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    protected int $cooperativeId;
    protected string $startDate;
    protected string $endDate;

    public function __construct(int $cooperativeId, string $startDate, string $endDate)
    {
        $this->cooperativeId = $cooperativeId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function collection()
    {
        $service = new FinancialReportService();
        $data = $service->getEquityStatement($this->cooperativeId, $this->startDate, $this->endDate);

        $rows = [];
        
        // Beginning balance
        $rows[] = [
            'Saldo Awal',
            $data['beginning']['simpanan_pokok'] ?? 0,
            $data['beginning']['simpanan_wajib'] ?? 0,
            $data['beginning']['shu'] ?? 0,
            $data['beginning']['cadangan'] ?? 0,
            $data['beginning']['hibah'] ?? 0,
            $data['beginning']['other_comprehensive'] ?? 0,
        ];
        
        $rows[] = ['', '', '', '', '', '', ''];
        $rows[] = ['Perubahan ekuitas:', '', '', '', '', '', ''];
        
        // Changes
        foreach ($data['changes'] ?? [] as $change) {
            $rows[] = [
                $change['description'],
                $change['simpanan_pokok'] ?? 0,
                $change['simpanan_wajib'] ?? 0,
                $change['shu'] ?? 0,
                $change['cadangan'] ?? 0,
                $change['hibah'] ?? 0,
                $change['other_comprehensive'] ?? 0,
            ];
        }
        
        $rows[] = ['', '', '', '', '', '', ''];
        
        // Ending balance
        $rows[] = [
            'Saldo Akhir',
            $data['ending']['simpanan_pokok'] ?? 0,
            $data['ending']['simpanan_wajib'] ?? 0,
            $data['ending']['shu'] ?? 0,
            $data['ending']['cadangan'] ?? 0,
            $data['ending']['hibah'] ?? 0,
            $data['ending']['other_comprehensive'] ?? 0,
        ];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            '',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'SHU',
            'Cadangan',
            'Hibah',
            'Penghasilan Komprehensif Lain',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Header styling
        $sheet->getStyle('A1:G1')->applyFromArray([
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
        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Number format for amount columns
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('B2:G' . $lastRow)->getNumberFormat()
            ->setFormatCode('#,##0');

        return [];
    }

    public function title(): string
    {
        return 'Laporan Perubahan Ekuitas';
    }
}

