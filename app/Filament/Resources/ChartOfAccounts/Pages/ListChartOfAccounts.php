<?php

namespace App\Filament\Resources\ChartOfAccounts\Pages;

use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListChartOfAccounts extends ListRecords
{
    protected static string $resource = ChartOfAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
