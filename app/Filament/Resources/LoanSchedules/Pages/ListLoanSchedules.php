<?php

namespace App\Filament\Resources\LoanSchedules\Pages;

use App\Filament\Resources\LoanSchedules\LoanScheduleResource;
use App\Filament\Resources\LoanSchedules\Widgets\LoanScheduleWidget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListLoanSchedules extends ListRecords
{
    protected static string $resource = LoanScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // CreateAction::make()
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            LoanScheduleWidget::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-list-bullet')
                ->badge($this->getModel()::count()),

            'pending' => Tab::make('Belum Lunas')
                ->icon('heroicon-o-clock')
                ->badge($this->getModel()::where('status', 'pending')->count())
                ->modifyQueryUsing(fn(\Illuminate\Database\Eloquent\Builder $query) => $query->where('status', 'pending')),

            'paid' => Tab::make('Sudah Lunas')
                ->icon('heroicon-o-check-circle')
                ->badge($this->getModel()::where('status', 'paid')->count())
                ->modifyQueryUsing(fn(\Illuminate\Database\Eloquent\Builder $query) => $query->where('status', 'paid')),

            'overdue' => Tab::make('Terlambat')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge($this->getModel()::where('status', 'overdue')->count())
                ->modifyQueryUsing(fn(\Illuminate\Database\Eloquent\Builder $query) => $query->where('status', 'overdue')),
        ];
    }
}
