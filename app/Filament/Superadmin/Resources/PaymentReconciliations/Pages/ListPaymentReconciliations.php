<?php

namespace App\Filament\Superadmin\Resources\PaymentReconciliations\Pages;

use App\Filament\Superadmin\Resources\PaymentReconciliations\PaymentReconciliationResource;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ListPaymentReconciliations extends ListRecords
{
    protected static string $resource = PaymentReconciliationResource::class;

    public function getSubheading(): ?string
    {
        return 'Pencocokan harian pembayaran VA dengan laporan BTN (/transfer-va/report). Berjalan otomatis pukul 02:00 untuk transaksi kemarin.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runReconciliation')
                ->label('Jalankan Rekonsiliasi')
                ->icon(Heroicon::OutlinedArrowPath)
                ->schema([
                    DatePicker::make('date')
                        ->label('Tanggal transaksi')
                        ->default(now()->subDay())
                        ->maxDate(now())
                        ->native(false)
                        ->required(),
                ])
                ->action(fn (array $data, Action $action) => PaymentReconciliationResource::runReconciliation(
                    Carbon::parse($data['date'])->startOfDay(),
                    $action,
                )),
        ];
    }
}
