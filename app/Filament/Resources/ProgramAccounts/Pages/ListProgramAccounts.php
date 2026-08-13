<?php

namespace App\Filament\Resources\ProgramAccounts\Pages;

use App\Exports\ProgramTabungan\ProgramAccountExport;
use App\Filament\Resources\ProgramAccounts\ProgramAccountResource;
use App\Filament\Resources\ProgramAccounts\Widgets\ProgramAccountStats;
use App\Models\ProgramPackage;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Maatwebsite\Excel\Facades\Excel;

class ListProgramAccounts extends ListRecords
{
    protected static string $resource = ProgramAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Section::make('Filter Export')
                        ->description('Pilih filter untuk export rekening tabungan')
                        ->schema([
                            Select::make('status')
                                ->label('Filter Status')
                                ->placeholder('Semua Status')
                                ->options([
                                    'saving' => 'Sedang Menabung',
                                    'target_reached' => 'Target Tercapai',
                                    'booking_requested' => 'Booking Dipesan',
                                    'booking_processed' => 'Booking Diproses',
                                    'booking_completed' => 'Booking Selesai',
                                    'cancelled' => 'Dibatalkan',
                                ])
                                ->native(false)
                                ->helperText('Kosongkan untuk export semua status'),

                            Select::make('program_package_id')
                                ->label('Filter Paket Tabungan')
                                ->placeholder('Semua Paket')
                                ->options(ProgramPackage::where('is_active', true)->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->native(false)
                                ->helperText('Kosongkan untuk export semua paket'),
                        ])
                        ->columns(2),
                ])
                ->modalHeading('Export Rekening Tabungan')
                ->modalDescription('Pilih status dan paket untuk export data')
                ->action(function (array $data) {
                    $cooperativeId = Filament::getTenant()?->id;

                    $filename = 'rekening-tabungan-'.now()->format('Y-m-d-His').'.xlsx';

                    return Excel::download(
                        new ProgramAccountExport(
                            $cooperativeId,
                            $data['status'] ?? null,
                            $data['program_package_id'] ?? null
                        ),
                        $filename
                    );
                }),

            CreateAction::make()
                ->label('Buat Rekening Tabungan Baru')
                ->icon('heroicon-o-plus-circle'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProgramAccountStats::class,
        ];
    }
}
