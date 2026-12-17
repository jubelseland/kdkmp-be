<?php

namespace App\Filament\Resources\SavingObligations\Pages;

use App\Filament\Resources\SavingObligations\Actions\GenerateBulkObligationsAction;
use App\Filament\Resources\SavingObligations\Actions\ReleaseAllObligationsAction;
use App\Filament\Resources\SavingObligations\SavingObligationResource;
use App\Models\SavingObligation;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSavingObligations extends ListRecords
{
    protected static string $resource = SavingObligationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GenerateBulkObligationsAction::make(),
            ReleaseAllObligationsAction::make(),

            CreateAction::make()
                ->label('Tambah Tagihan Manual')
                ->color('gray')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Tagihan Manual'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Kewajiban')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(SavingObligation::query()->count())
                ->badgeColor('primary'),

            'pending' => Tab::make('Belum Dibayar')
                ->icon('heroicon-o-clock')
                ->badge(SavingObligation::query()->where('status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            'paid' => Tab::make('Lunas')
                ->icon('heroicon-o-check-circle')
                ->badge(SavingObligation::query()->where('status', 'paid')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),

            'overdue' => Tab::make('Terlambat')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge(SavingObligation::query()->where('status', 'overdue')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'overdue')),

            'released' => Tab::make('Ditampilkan')
                ->icon('heroicon-o-eye')
                ->badge(SavingObligation::query()->where('is_release', true)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_release', true)),

            'draft' => Tab::make('Belum Ditampilkan')
                ->icon('heroicon-o-eye-slash')
                ->badge(SavingObligation::query()->where('is_release', false)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_release', false)),
        ];
    }
}
