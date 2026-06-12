<?php

namespace App\Filament\Resources\LoanSchedules\Pages;

use App\Exports\LoanScheduleExport;
use App\Filament\Resources\LoanSchedules\LoanScheduleResource;
use App\Filament\Resources\LoanSchedules\Widgets\LoanScheduleWidget;
use App\Models\LoanSchedule;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListLoanSchedules extends ListRecords
{
    protected static string $resource = LoanScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Select::make('status')
                        ->label('Filter Status')
                        ->placeholder('Semua Status')
                        ->options([
                            'pending' => 'Belum Lunas',
                            'paid' => 'Sudah Lunas',
                            'overdue' => 'Terlambat',
                            'partial' => 'Sebagian',
                        ])
                        ->native(false),
                    DatePicker::make('due_date_start')
                        ->label('Jatuh Tempo Mulai')
                        ->maxDate(fn ($get) => $get('due_date_end') ?: now())
                        ->reactive(),
                    DatePicker::make('due_date_end')
                        ->label('Jatuh Tempo Akhir')
                        ->minDate(fn ($get) => $get('due_date_start'))
                        ->maxDate(now())
                        ->reactive(),
                ])
                ->modalHeading('Export Jadwal Angsuran')
                ->modalDescription('Pilih filter untuk export jadwal angsuran')
                ->action(function (array $data) {
                    $query = LoanSchedule::query()->with(['cooperative', 'loan.member']);

                    $user = Auth::user();
                    if ($user && $user->cooperative_id) {
                        $query->where('cooperative_id', $user->cooperative_id);
                    }

                    if (! empty($data['status'])) {
                        $query->where('status', $data['status']);
                    } else {
                        $activeTab = $this->activeTab ?? null;
                        if ($activeTab && $activeTab !== 'all') {
                            $query->where('status', $activeTab);
                        }
                    }

                    if (! empty($data['due_date_start'])) {
                        $query->whereDate('due_date', '>=', Carbon::parse($data['due_date_start'])->startOfDay());
                    }

                    if (! empty($data['due_date_end'])) {
                        $query->whereDate('due_date', '<=', Carbon::parse($data['due_date_end'])->endOfDay());
                    }

                    $query->orderBy('due_date');

                    $fileName = 'Jadwal_Angsuran_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(new LoanScheduleExport($query), $fileName);
                }),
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
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            'paid' => Tab::make('Sudah Lunas')
                ->icon('heroicon-o-check-circle')
                ->badge($this->getModel()::where('status', 'paid')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),

            'overdue' => Tab::make('Terlambat')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge($this->getModel()::where('status', 'overdue')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'overdue')),
        ];
    }
}
