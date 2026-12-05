<?php

namespace App\Filament\Resources\PosShifts\Actions;

use App\Models\PosShift;
use App\Services\PosShiftReportBuilder;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;

/**
 * Cetak ulang rekap tutup kasir ke printer Bluetooth. Shift yang masih terbuka belum punya rekap.
 */
class PrintPosShiftReportAction
{
    public static function make(): Action
    {
        return Action::make('reprint_shift_bluetooth')
            ->label('Cetak rekap')
            ->icon('heroicon-o-printer')
            ->visible(fn (PosShift $record): bool => ! $record->isOpen())
            ->modalHeading('Cetak ulang rekap (Bluetooth)')
            ->modalWidth('md')
            ->modalContent(fn (PosShift $record): View => view('filament.pos.reprint-bluetooth-modal', [
                'payload' => app(PosShiftReportBuilder::class)->build($record),
                'printFunction' => 'printPosThermalReport',
                'buttonLabel' => 'Cetak rekap ke Bluetooth',
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }
}
