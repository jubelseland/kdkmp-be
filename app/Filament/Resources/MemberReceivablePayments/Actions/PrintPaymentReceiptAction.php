<?php

namespace App\Filament\Resources\MemberReceivablePayments\Actions;

use App\Models\MemberReceivablePayment;
use App\Services\MemberReceivablePaymentReceiptBuilder;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;

/** Cetak (ulang) bukti pelunasan ke printer Bluetooth. */
class PrintPaymentReceiptAction
{
    public static function make(): Action
    {
        return Action::make('printPaymentReceipt')
            ->label('Cetak bukti')
            ->icon('heroicon-o-printer')
            ->visible(fn (MemberReceivablePayment $record): bool => ! $record->isRefund())
            ->modalHeading('Cetak bukti pelunasan (Bluetooth)')
            ->modalWidth('md')
            ->modalContent(fn (MemberReceivablePayment $record): View => view('filament.pos.reprint-bluetooth-modal', [
                'payload' => app(MemberReceivablePaymentReceiptBuilder::class)->buildFor($record),
                'printFunction' => 'printPosThermalReport',
                'buttonLabel' => 'Cetak bukti ke Bluetooth',
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }
}
