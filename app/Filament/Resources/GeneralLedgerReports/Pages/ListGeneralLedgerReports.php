<?php

namespace App\Filament\Resources\GeneralLedgerReports\Pages;

use App\Exports\GeneralLedgerExport;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ListGeneralLedgerReports extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = GeneralLedgerReportResource::class;

    protected function getTableQuery(): Builder
    {
        $cooperativeId = filament()->getTenant()?->id;

        ['start' => $startDate, 'end' => $endDate] = GeneralLedgerReportResource::periodFromFilters($this->tableFilters ?? []);

        // Calculate beginning balance date (day before start_date)
        $beginningDate = Carbon::parse($startDate)->subDay()->format('Y-m-d');

        return ChartOfAccount::query()
            ->forCooperative($cooperativeId)
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.normal_balance',
                // Beginning balance (before start_date)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as beginning_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as beginning_credit'),
                // Period transactions (within date range)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as period_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as period_credit'),
                // Total (beginning + period)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as total_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as total_credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) use ($cooperativeId) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([
                $beginningDate, // beginning_debit
                $beginningDate, // beginning_credit
                $startDate,
                $endDate, // period_debit
                $startDate,
                $endDate, // period_credit
                $endDate, // total_debit
                $endDate, // total_credit
            ], 'select');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Buku Besar')
                ->modalDescription(function (): string {
                    $period = GeneralLedgerReportResource::periodFromFilters($this->tableFilters ?? []);

                    return 'Periode '.Carbon::parse($period['start'])->format('d/m/Y').' sampai '.Carbon::parse($period['end'])->format('d/m/Y').', sesuai filter di halaman ini.';
                })
                ->modalSubmitActionLabel('Unduh')
                ->action(function () {
                    $period = GeneralLedgerReportResource::periodFromFilters($this->tableFilters ?? []);

                    return Excel::download(
                        new GeneralLedgerExport(filament()->getTenant()?->id, $period['start'], $period['end']),
                        'Buku_Besar_'.$period['start'].'_to_'.$period['end'].'.xlsx'
                    );
                }),
        ];
    }
}
