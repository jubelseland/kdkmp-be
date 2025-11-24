<?php

namespace App\Filament\Resources\CourierWithdrawals\Pages;

use App\Filament\Resources\CourierWithdrawals\CourierWithdrawalResource;
use App\Models\CourierWithdrawal;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListCourierWithdrawals extends ListRecords
{
    protected static string $resource = CourierWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Pengajuan Tarik Saldo')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Pengajuan Tarik Saldo'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(CourierWithdrawal::query()->count())
                ->badgeColor('info'),

            'requested' => Tab::make('Permintaan')
                ->icon('heroicon-o-clock')
                ->badge(CourierWithdrawal::query()->where('status', 'requested')->count())
                ->badgeColor('warning'),

            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-o-check-circle')
                ->badge(CourierWithdrawal::query()->where('status', 'approved')->count())
                ->badgeColor('success'),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-o-x-circle')
                ->badge(CourierWithdrawal::query()->where('status', 'rejected')->count())
                ->badgeColor('danger'),

            'disbursed' => Tab::make('Dicairkan')
                ->icon('heroicon-o-banknotes')
                ->badge(CourierWithdrawal::query()->where('status', 'disbursed')->count())
                ->badgeColor('info'),

            'cancelled' => Tab::make('Dibatalkan')
                ->icon('heroicon-o-no-symbol')
                ->badge(CourierWithdrawal::query()->where('status', 'cancelled')->count())
        ];
    }
}
