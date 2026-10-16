<?php

namespace App\Filament\Resources\ChartOfAccounts\Pages;

use App\Exports\ChartOfAccountExport;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListChartOfAccounts extends ListRecords
{
    protected static string $resource = ChartOfAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(function (): BinaryFileResponse {
                    $query = $this->getFilteredSortedTableQuery();

                    return Excel::download(
                        new ChartOfAccountExport($query),
                        'Kode_Akun_'.now()->format('Y-m-d_His').'.xlsx'
                    );
                }),

            CreateAction::make()
                ->label('Tambah Kode Akun')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Kode Akun')
                ->mutateFormDataUsing(function (array $data): array {
                    if ($tenant = Filament::getTenant()) {
                        $data['cooperative_id'] = $tenant->getKey();
                    }

                    return $data;
                }),
        ];
    }
}
