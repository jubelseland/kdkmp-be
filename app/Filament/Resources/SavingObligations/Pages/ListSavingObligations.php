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
        $counts = SavingObligation::query()
            ->selectRaw('status, is_release, COUNT(*) as total')
            ->groupBy('status', 'is_release')
            ->get();

        $byStatus = fn (string $status): int => (int) $counts->where('status', $status)->sum('total');
        $released = (int) $counts->filter(fn ($row): bool => (bool) $row->is_release)->sum('total');

        return [
            'all' => Tab::make('Semua Kewajiban')
                ->icon('heroicon-o-rectangle-stack')
                ->badge((int) $counts->sum('total'))
                ->badgeColor('primary'),

            'pending' => Tab::make('Belum Dibayar')
                ->icon('heroicon-o-clock')
                ->badge($byStatus('pending'))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            'paid' => Tab::make('Lunas')
                ->icon('heroicon-o-check-circle')
                ->badge($byStatus('paid'))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),

            'overdue' => Tab::make('Terlambat')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge($byStatus('overdue'))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'overdue')),

            'released' => Tab::make('Ditampilkan')
                ->icon('heroicon-o-eye')
                ->badge($released)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_release', true)),

            'draft' => Tab::make('Belum Ditampilkan')
                ->icon('heroicon-o-eye-slash')
                ->badge((int) $counts->sum('total') - $released)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_release', false)),
        ];
    }
}
