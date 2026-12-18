<?php

namespace App\Exports;

use App\Services\LoanCollectibilityService;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Ekspor laporan kolektibilitas pinjaman: ringkasan per tingkat dan daftar pinjaman berjalan. */
class LoanCollectibilityExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly int $cooperativeId,
        private readonly LoanCollectibilityService $service,
    ) {}

    /**
     * @return list<MemberCreditSheetExport>
     */
    public function sheets(): array
    {
        return [
            new MemberCreditSheetExport(
                'Ringkasan',
                ['Kolektibilitas', 'Jumlah Pinjaman', 'Sisa Pokok', 'Penyisihan (PPAP)'],
                $this->summaryRows(),
            ),
            new MemberCreditSheetExport(
                'Daftar Pinjaman',
                ['Nomor Pinjaman', 'Anggota', 'Jatuh Tempo Tertua', 'Terlambat (hari)', 'Kolektibilitas', 'Sisa Pokok', 'Penyisihan (PPAP)'],
                $this->loanRows(),
            ),
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    private function summaryRows(): array
    {
        $summary = $this->service->summary($this->cooperativeId);

        $rows = collect($summary['levels'])
            ->map(fn (array $level): array => [$level['label'], $level['loans'], $level['outstanding'], $level['provision']])
            ->values()
            ->all();

        $rows[] = ['Total', $summary['total_loans'], $summary['total_outstanding'], $summary['total_provision']];
        $rows[] = ['Rasio NPL (%)', $summary['npl_ratio'], '', ''];

        return $rows;
    }

    /**
     * @return list<list<mixed>>
     */
    private function loanRows(): array
    {
        return $this->service->openLoansQuery($this->cooperativeId)
            ->with('member')
            ->orderBy('oldest_unpaid_due_date')
            ->get()
            ->map(function ($loan): array {
                $daysLate = $this->service->daysLate($loan);
                $level = $this->service->classify($daysLate);
                $outstanding = (float) $loan->getAttribute('outstanding_principal');

                return [
                    $loan->loan_number,
                    $loan->member?->full_name ?? '',
                    $loan->getAttribute('oldest_unpaid_due_date') ? Carbon::parse($loan->getAttribute('oldest_unpaid_due_date'))->format('d/m/Y') : '',
                    $daysLate,
                    $level['label'],
                    $outstanding,
                    $outstanding * (float) $level['provision_rate'] / 100,
                ];
            })
            ->values()
            ->all();
    }
}
