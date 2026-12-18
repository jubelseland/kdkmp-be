<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\LoanTypes\LoanTypeResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLoans extends ListRecords
{
    protected static string $resource = LoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ajukan Pinjaman')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Pengajuan Pinjaman'),
            Action::make('collectibilityReport')
                ->label('Kolektibilitas')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->url(fn (): string => LoanResource::getUrl('collectibility')),
            Action::make('manageLoanTypes')
                ->label('Atur Jenis Pinjaman')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->url(fn (): string => LoanTypeResource::getUrl('index'))
                ->visible(fn (): bool => in_array(LoanTypeResource::class, Filament::getCurrentPanel()?->getResources() ?? [], true)
                    && LoanTypeResource::canAccess()),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-list-bullet')
                ->badge($this->getModel()::count()),

            'pending' => Tab::make('Pending')
                ->icon('heroicon-o-clock')
                ->badge($this->getModel()::where('status', 'pending')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-o-check-circle')
                ->badge($this->getModel()::where('status', 'approved')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')),

            'active' => Tab::make('Berjalan')
                ->icon('heroicon-o-banknotes')
                ->badge($this->getModel()::where('status', 'active')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'active')),

            'completed' => Tab::make('Selesai')
                ->icon('heroicon-o-check-circle')
                ->badge($this->getModel()::where('status', 'completed')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-o-x-circle')
                ->badge($this->getModel()::where('status', 'rejected')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected')),
        ];
    }
}
