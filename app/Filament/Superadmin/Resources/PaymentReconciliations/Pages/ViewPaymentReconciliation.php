<?php

namespace App\Filament\Superadmin\Resources\PaymentReconciliations\Pages;

use App\Filament\Superadmin\Resources\PaymentReconciliations\PaymentReconciliationResource;
use App\Models\PaymentGatewayReconciliation;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPaymentReconciliation extends ViewRecord
{
    protected static string $resource = PaymentReconciliationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rerunReconciliation')
                ->label('Jalankan Ulang')
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalDescription('Ambil ulang laporan BTN untuk tanggal ini dan cocokkan kembali. Hasil sebelumnya akan ditimpa.')
                ->action(function (Action $action): void {
                    /** @var PaymentGatewayReconciliation $record */
                    $record = $this->getRecord();
                    PaymentReconciliationResource::runReconciliation($record->reconciliation_date->copy(), $action);
                    $this->refreshFormData(['status', 'bank_count', 'local_count', 'matched_count', 'discrepancy_count', 'discrepancies', 'error', 'reconciled_at']);
                }),
        ];
    }
}
