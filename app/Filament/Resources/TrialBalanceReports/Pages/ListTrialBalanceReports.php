<?php

namespace App\Filament\Resources\TrialBalanceReports\Pages;

use App\Exports\TrialBalanceExport;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ListTrialBalanceReports extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = TrialBalanceReportResource::class;

    protected function getTableQuery(): Builder
    {
        $cooperativeId = filament()->getTenant()?->id;
        $reportDate = TrialBalanceReportResource::reportDate($this->tableFilters ?? []);

        return ChartOfAccount::query()
            ->forCooperative($cooperativeId)
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.account_type',
                'chart_of_accounts.normal_balance',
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
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.account_type', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([$reportDate, $reportDate], 'select');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Neraca Saldo')
                ->modalDescription(fn (): string => 'Neraca saldo per '.Carbon::parse(TrialBalanceReportResource::reportDate($this->tableFilters ?? []))->format('d/m/Y').', sesuai filter di halaman ini.')
                ->modalSubmitActionLabel('Unduh')
                ->action(function () {
                    $reportDate = TrialBalanceReportResource::reportDate($this->tableFilters ?? []);

                    return Excel::download(
                        new TrialBalanceExport(filament()->getTenant()?->id, $reportDate),
                        'Neraca_Saldo_'.$reportDate.'.xlsx'
                    );
                }),
        ];
    }
}
