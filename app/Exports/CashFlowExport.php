<?php

namespace App\Exports;

use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;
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
        // Get Kas account (111)
        $kasAccount = ChartOfAccount::where('cooperative_id', $this->cooperativeId)
            ->where('code', '111')
            ->first();

        if (!$kasAccount) {
            return collect([
                ['LAPORAN ARUS KAS', ''],
                ['Akun Kas (111) tidak ditemukan', ''],
            ]);
        }

        // Get cash flow data using the same query as ListCashFlowReports
        $cashFlowData = DB::table('journal_entry_details')
            ->select([
                'journal_entries.description as account_name',
                'other_detail_coa.cash_flow_category as category',
                DB::raw('(journal_entry_details.debit_amount - journal_entry_details.credit_amount) as cash_amount'),
            ])
            ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
            ->join('journal_entry_details as other_detail', function($join) use ($kasAccount) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'other_detail.journal_entry_id')
                     ->where('other_detail.chart_of_account_id', '!=', $kasAccount->id);
            })
            ->join('chart_of_accounts as other_detail_coa', 'other_detail.chart_of_account_id', '=', 'other_detail_coa.id')
            ->where('journal_entry_details.chart_of_account_id', $kasAccount->id)
            ->where('journal_entries.cooperative_id', $this->cooperativeId)
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.journal_date', [$this->startDate, $this->endDate])
            ->whereNotNull('other_detail_coa.cash_flow_category')
            ->groupBy('journal_entry_details.journal_entry_id', 'other_detail_coa.cash_flow_category', 'journal_entry_details.debit_amount', 'journal_entry_details.credit_amount', 'journal_entries.description')
            ->orderByRaw("FIELD(other_detail_coa.cash_flow_category, 'Operasional', 'Investasi', 'Pendanaan')")
            ->get();

        // Group by category
        $grouped = $cashFlowData->groupBy('category');

        $rows = [];

        // Header
        $rows[] = ['LAPORAN ARUS KAS', ''];
        $rows[] = ['Periode: ' . $this->startDate . ' s/d ' . $this->endDate, ''];
        $rows[] = ['', ''];

        // Process each category
        $totalOperasional = 0;
        $totalInvestasi = 0;
        $totalPendanaan = 0;

        // KEGIATAN OPERASI
        if ($grouped->has('Operasional')) {
            $rows[] = ['KEGIATAN OPERASI', ''];
            foreach ($grouped['Operasional'] as $item) {
                $rows[] = ['  ' . $item->account_name, $item->cash_amount];
                $totalOperasional += $item->cash_amount;
            }
            $rows[] = ['Jumlah arus kas operasi', $totalOperasional];
            $rows[] = ['', ''];
        }

        // KEGIATAN INVESTASI
        if ($grouped->has('Investasi')) {
            $rows[] = ['KEGIATAN INVESTASI', ''];
            foreach ($grouped['Investasi'] as $item) {
                $rows[] = ['  ' . $item->account_name, $item->cash_amount];
                $totalInvestasi += $item->cash_amount;
            }
            $rows[] = ['Jumlah arus kas investasi', $totalInvestasi];
            $rows[] = ['', ''];
        }

        // KEGIATAN PENDANAAN
        if ($grouped->has('Pendanaan')) {
            $rows[] = ['KEGIATAN PENDANAAN', ''];
            foreach ($grouped['Pendanaan'] as $item) {
                $rows[] = ['  ' . $item->account_name, $item->cash_amount];
                $totalPendanaan += $item->cash_amount;
            }
            $rows[] = ['Jumlah arus kas pendanaan', $totalPendanaan];
            $rows[] = ['', ''];
        }

        // SUMMARY
        $netCashFlow = $totalOperasional + $totalInvestasi + $totalPendanaan;

        // Get beginning cash balance
        $beginningCash = DB::table('journal_entry_details')
            ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entry_details.chart_of_account_id', $kasAccount->id)
            ->where('journal_entries.cooperative_id', $this->cooperativeId)
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.journal_date', '<', $this->startDate)
            ->selectRaw('SUM(journal_entry_details.debit_amount - journal_entry_details.credit_amount) as balance')
            ->value('balance') ?? 0;

        $endingCash = $beginningCash + $netCashFlow;

        $rows[] = ['KENAIKAN (PENURUNAN)', $netCashFlow];
        $rows[] = ['SALDO AWAL', $beginningCash];
        $rows[] = ['SALDO AKHIR', $endingCash];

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
        // Header styling (row 1)
        $sheet->getStyle('A1:B1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4F46E5'],
            ],
            'font' => [
                'color' => ['rgb' => 'FFFFFF'],
                'bold' => true,
            ],
        ]);

        // Auto-size columns
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setWidth(20);

        // Number format for amount column (currency format)
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('B4:B' . $lastRow)->getNumberFormat()
            ->setFormatCode('_("Rp"* #,##0_);_("Rp"* (#,##0);_("Rp"* "-"_);_(@_)');

        // Bold for category headers and subtotals
        for ($row = 1; $row <= $lastRow; $row++) {
            $cellValue = $sheet->getCell('A' . $row)->getValue();

            // Category headers (KEGIATAN...)
            if (strpos($cellValue, 'KEGIATAN') !== false ||
                strpos($cellValue, 'LAPORAN') !== false ||
                strpos($cellValue, 'KENAIKAN') !== false ||
                strpos($cellValue, 'SALDO') !== false) {
                $sheet->getStyle('A' . $row . ':B' . $row)->applyFromArray([
                    'font' => ['bold' => true],
                ]);
            }

            // Subtotals (Jumlah arus kas...)
            if (strpos($cellValue, 'Jumlah arus kas') !== false) {
                $sheet->getStyle('A' . $row . ':B' . $row)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F3F4F6'],
                    ],
                ]);
            }
        }

        return [];
    }

    public function title(): string
    {
        return 'Laporan Arus Kas';
    }
}

