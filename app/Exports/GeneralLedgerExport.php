<?php

namespace App\Exports;

use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GeneralLedgerExport implements FromCollection, WithHeadings, WithStyles, WithTitle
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
        $accounts = ChartOfAccount::query()
            ->select([
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.normal_balance',
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as total_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as total_credit'),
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
            ->setBindings([$this->startDate, $this->endDate, $this->startDate, $this->endDate], 'select')
            ->get();

        return $accounts->map(function ($account) {
            $balance = $account->normal_balance === 'debit'
                ? $account->total_debit - $account->total_credit
                : $account->total_credit - $account->total_debit;

            return [
                $account->code,
                $account->name,
                $account->total_debit ?: '-',
                $account->total_credit ?: '-',
                abs($balance),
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

        // Number format for amount columns
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle('C2:E' . $lastRow)->getNumberFormat()
            ->setFormatCode('#,##0');

        return [];
    }

    public function title(): string
    {
        return 'Buku Besar';
    }
}
