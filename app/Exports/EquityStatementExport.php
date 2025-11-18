<?php

namespace App\Exports;

use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;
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
        // Get equity accounts with transactions in the period
        // Using the same query as ListEquityStatementReports
        $accounts = ChartOfAccount::query()
            ->select([
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.normal_balance',
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $this->cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->where('chart_of_accounts.category', 'Modal')
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.category', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([$this->startDate, $this->endDate, $this->startDate, $this->endDate], 'select')
            ->get();

        $rows = [];

        // Header
        $rows[] = ['LAPORAN PERUBAHAN EKUITAS', '', '', ''];
        $rows[] = ['Periode: ' . $this->startDate . ' s/d ' . $this->endDate, '', '', ''];
        $rows[] = ['', '', '', ''];

        // Data rows
        $totalCredit = 0;
        $totalDebit = 0;
        $totalBalance = 0;

        foreach ($accounts as $account) {
            $debit = $account->debit ?? 0;
            $credit = $account->credit ?? 0;
            $balance = $account->normal_balance === 'debit' ? $debit - $credit : $credit - $debit;

            $rows[] = [
                $account->code,
                $account->name,
                $credit > 0 ? $credit : null,  // Penambahan (credit)
                $debit > 0 ? $debit : null,    // Pengurangan (debit)
                abs($balance),                  // Saldo
            ];

            $totalCredit += $credit;
            $totalDebit += $debit;
            $totalBalance += abs($balance);
        }

        // Total row
        $rows[] = ['', '', '', '', ''];
        $rows[] = [
            '',
            'TOTAL',
            $totalCredit,
            $totalDebit,
            $totalBalance,
        ];

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Kode Akun',
            'Nama Akun',
            'Penambahan',
            'Pengurangan',
            'Saldo',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Title styling (row 1)
        $sheet->getStyle('A1:E1')->applyFromArray([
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
        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Number format for amount columns (currency format)
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('C4:E' . $lastRow)->getNumberFormat()
            ->setFormatCode('_("Rp"* #,##0_);_("Rp"* (#,##0);_("Rp"* "-"_);_(@_)');

        // Bold for total row
        $sheet->getStyle('A' . $lastRow . ':E' . $lastRow)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F3F4F6'],
            ],
        ]);

        return [];
    }

    public function title(): string
    {
        return 'Laporan Perubahan Ekuitas';
    }
}
