<?php

namespace App\Exports;

use App\Services\FinancialReportService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CashFlowExport implements FromCollection, WithHeadings, WithStyles, WithTitle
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
        $data = $service->getCashFlowStatement($this->cooperativeId, $this->startDate, $this->endDate);

        $rows = [];

        // Header
        $rows[] = ['LAPORAN ARUS KAS', ''];
        $rows[] = ['Periode: ' . $this->startDate . ' s/d ' . $this->endDate, ''];
        $rows[] = ['', ''];

        // KEGIATAN OPERASI
        $rows[] = ['KEGIATAN OPERASI', ''];
        foreach ($data['operating_activities']['items'] ?? [] as $item) {
            $rows[] = ['  ' . $item['account_name'], number_format($item['net_amount'], 0, ',', '.')];
        }
        $rows[] = ['Jumlah arus kas operasi', number_format($data['operating_activities']['total'] ?? 0, 0, ',', '.')];
        $rows[] = ['', ''];

        // KEGIATAN INVESTASI
        $rows[] = ['KEGIATAN INVESTASI', ''];
        foreach ($data['investing_activities']['items'] ?? [] as $item) {
            $rows[] = ['  ' . $item['account_name'], number_format($item['net_amount'], 0, ',', '.')];
        }
        $rows[] = ['Jumlah arus kas investasi', number_format($data['investing_activities']['total'] ?? 0, 0, ',', '.')];
        $rows[] = ['', ''];

        // KEGIATAN PENDANAAN
        $rows[] = ['KEGIATAN PENDANAAN', ''];
        foreach ($data['financing_activities']['items'] ?? [] as $item) {
            $rows[] = ['  ' . $item['account_name'], number_format($item['net_amount'], 0, ',', '.')];
        }
        $rows[] = ['Jumlah arus kas pendanaan', number_format($data['financing_activities']['total'] ?? 0, 0, ',', '.')];
        $rows[] = ['', ''];

        // SUMMARY
        $rows[] = ['KENAIKAN (PENURUNAN)', number_format($data['net_cash_flow'] ?? 0, 0, ',', '.')];
        $rows[] = ['SALDO AWAL', number_format($data['beginning_cash_balance'] ?? 0, 0, ',', '.')];
        $rows[] = ['SALDO AKHIR', number_format($data['ending_cash_balance'] ?? 0, 0, ',', '.')];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Keterangan',
            'Jumlah',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Header styling
        $sheet->getStyle('A1:B1')->applyFromArray([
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
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setAutoSize(true);

        // Number format for amount column
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('B2:B' . $lastRow)->getNumberFormat()
            ->setFormatCode('#,##0');

        return [];
    }

    public function title(): string
    {
        return 'Laporan Arus Kas';
    }
}

