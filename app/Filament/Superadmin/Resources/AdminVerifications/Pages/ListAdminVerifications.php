<?php

namespace App\Filament\Superadmin\Resources\AdminVerifications\Pages;

use App\Filament\Superadmin\Resources\AdminVerifications\AdminVerificationResource;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAdminVerifications extends ListRecords
{
    protected static string $resource = AdminVerificationResource::class;

    public function getTabs(): array
    {
        // Samakan dengan AdminVerificationResource::getEloquentQuery() (filter tipe koperasi per panel).
        $baseQuery = AdminVerificationResource::getEloquentQuery();

        return [
            'pending' => Tab::make('Menunggu Verifikasi')
                ->icon('heroicon-m-clock')
                ->badge((clone $baseQuery)->where('status', User::STATUS_PENDING)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', User::STATUS_PENDING)),
            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-m-check-badge')
                ->badge((clone $baseQuery)->where('status', User::STATUS_APPROVED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', User::STATUS_APPROVED)),
            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-m-x-circle')
                ->badge((clone $baseQuery)->where('status', User::STATUS_REJECTED)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', User::STATUS_REJECTED)),
            'all' => Tab::make('Semua')
                ->icon('heroicon-m-rectangle-stack')
                ->badge((clone $baseQuery)->count())
                ->badgeColor('info'),
        ];
    }
}
