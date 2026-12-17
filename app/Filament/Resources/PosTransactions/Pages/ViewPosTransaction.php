<?php

namespace App\Filament\Resources\PosTransactions\Pages;

use App\Filament\Resources\PosTransactions\Actions\RefundPosTransactionAction;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\PosTransactions\Schemas\PosTransactionInfolist;
use App\Services\PosReceiptPayloadBuilder;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class ViewPosTransaction extends ViewRecord
{
    protected static string $resource = PosTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reprint_bluetooth')
                ->label('Cetak ulang struk')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->modalHeading('Cetak ulang struk (Bluetooth)')
                ->modalWidth('md')
                ->modalContent(fn (): View => view('filament.pos.reprint-bluetooth-modal', [
                    'payload' => PosReceiptPayloadBuilder::forBluetooth(
                        $this->record->loadMissing(['paymentMethod', 'details.product', 'store', 'cashier']),
                        Auth::user()?->name
                    ),
                ]))
                ->modalSubmitAction(false)
                ->visible(fn (): bool => $this->record !== null && $this->record->details()->exists()),
            RefundPosTransactionAction::make()
                ->label('Proses Return'),
        ];
    }

    public function getTitle(): string
    {
        return 'Detail Pesanan';
    }

    public function infolist(Schema $schema): Schema
    {
        return PosTransactionInfolist::configure($schema);
    }
}
