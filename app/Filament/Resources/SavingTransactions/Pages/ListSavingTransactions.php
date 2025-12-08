<?php

namespace App\Filament\Resources\SavingTransactions\Pages;

use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Filament\Resources\SavingTransactions\Widgets\SavingTransactionWidget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use App\Models\SavingTransaction;
use Illuminate\Database\Eloquent\Builder;
use Filament\Support\Icons\Heroicon;

class ListSavingTransactions extends ListRecords
{
    protected static string $resource = SavingTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Transaksi Simpanan')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Transaksi Simpanan'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingTransactionWidget::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua transaksi')
                ->icon('heroicon-m-credit-card')
                ->badge(SavingTransaction::query()->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn(Builder $query) => $query),

            'pending' => Tab::make('Pending')
                ->icon('heroicon-m-clock')
                ->badge(SavingTransaction::query()->where('confirmation_status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('confirmation_status', 'pending')),

            'confirmed' => Tab::make('Dikonfirmasi')
                ->icon('heroicon-m-check-circle')
                ->badge(SavingTransaction::query()->where('confirmation_status', 'confirmed')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('confirmation_status', 'confirmed')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-m-x-circle')
                ->badge(SavingTransaction::query()->where('confirmation_status', 'rejected')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('confirmation_status', 'rejected')),
        ];
    }
}
