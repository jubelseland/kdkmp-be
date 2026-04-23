<?php

namespace App\Filament\Resources\SavingWithdrawals\Pages;

use App\Filament\Resources\SavingWithdrawals\SavingWithdrawalResource;
use App\Models\SavingWithdrawal;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSavingWithdrawals extends ListRecords
{
    protected static string $resource = SavingWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ajukan Penarikan')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Ajukan Penarikan')
                ->mutateFormDataUsing(function (array $data): array {
                    if ($tenant = Filament::getTenant()) {
                        $data['cooperative_id'] = $tenant->getKey();
                    }

                    return $data;
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Penarikan')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(SavingWithdrawal::query()->count())
                ->badgeColor('primary'),

            'requested' => Tab::make('Permintaan')
                ->icon('heroicon-o-clock')
                ->badge(SavingWithdrawal::query()->where('status', 'requested')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'requested')),

            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-o-check-circle')
                ->badge(SavingWithdrawal::query()->where('status', 'approved')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-o-x-circle')
                ->badge(SavingWithdrawal::query()->where('status', 'rejected')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected')),

            'disbursed' => Tab::make('Dicairkan')
                ->icon('heroicon-o-banknotes')
                ->badge(SavingWithdrawal::query()->where('status', 'disbursed')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'disbursed')),
        ];
    }
}
