<?php

namespace App\Filament\Resources\PaymentGatewayCallbackEvents\Pages;

use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use App\Models\PaymentGatewayCallbackEvent;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPaymentGatewayCallbackEvents extends ListRecords
{
    protected static string $resource = PaymentGatewayCallbackEventResource::class;

    public function getSubheading(): ?string
    {
        return 'Pembayaran VA BTN yang sudah diterima bank tetapi transaksinya tidak bisa diproses otomatis. Pilih Settle Ulang, Tandai Sudah Direfund, atau Tutup.';
    }

    public function getTabs(): array
    {
        return [
            'perlu_ditinjau' => Tab::make('Perlu Ditinjau')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(fn (): int => PaymentGatewayCallbackEventResource::getEloquentQuery()->needsReview()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('review_status', PaymentGatewayCallbackEvent::REVIEW_PENDING)),
            'selesai' => Tab::make('Selesai')
                ->icon('heroicon-m-check-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('review_status', '!=', PaymentGatewayCallbackEvent::REVIEW_PENDING)),
            'semua' => Tab::make('Semua'),
        ];
    }
}
