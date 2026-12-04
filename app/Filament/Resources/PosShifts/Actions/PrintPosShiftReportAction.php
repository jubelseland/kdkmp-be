<?php

namespace App\Filament\Resources\PosShifts\Actions;

use App\Models\PosShift;
use App\Services\DirectPrintService;
use App\Services\PosShiftReportBuilder;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Illuminate\Contracts\View\View;

/**
 * Cetak ulang rekap tutup kasir lewat printer kabel atau Bluetooth.
 */
class PrintPosShiftReportAction
{
    public static function make(): ActionGroup
    {
        return ActionGroup::make([
            Action::make('reprint_shift_cable')
                ->label('Printer kabel (Windows)')
                ->icon('heroicon-o-computer-desktop')
                ->visible(fn (PosShift $record): bool => ! $record->isOpen())
                ->action(fn (PosShift $record) => app(DirectPrintService::class)->printShiftReport($record)),
            Action::make('reprint_shift_bluetooth')
                ->label('Printer Bluetooth')
                ->icon('heroicon-o-signal')
                ->visible(fn (PosShift $record): bool => ! $record->isOpen())
                ->modalHeading('Cetak ulang rekap (Bluetooth)')
                ->modalWidth('md')
                ->modalContent(fn (PosShift $record): View => view('filament.pos.reprint-bluetooth-modal', [
                    'payload' => app(PosShiftReportBuilder::class)->build($record),
                    'printFunction' => 'printPosThermalReport',
                    'buttonLabel' => 'Cetak rekap ke Bluetooth',
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup'),
        ])
            ->label('Cetak rekap')
            // Grup ikut tersembunyi bila semua aksinya tersembunyi (shift masih terbuka belum punya rekap).
            ->icon('heroicon-o-printer');
    }
}
