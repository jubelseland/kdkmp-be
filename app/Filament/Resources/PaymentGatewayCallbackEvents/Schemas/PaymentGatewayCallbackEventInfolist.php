<?php

namespace App\Filament\Resources\PaymentGatewayCallbackEvents\Schemas;

use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use App\Models\PaymentGatewayCallbackEvent;
use App\Services\PaymentGateway\PaymentGatewayService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaymentGatewayCallbackEventInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Tinjauan')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextEntry::make('review_status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => PaymentGatewayCallbackEventResource::reviewStatusLabel($state))
                            ->color(fn (?string $state): string => PaymentGatewayCallbackEventResource::reviewStatusColor($state)),
                        TextEntry::make('cooperative.name')->label('Koperasi')->placeholder('-'),
                        TextEntry::make('review_reason')->label('Alasan masuk antrean'),
                        TextEntry::make('review_notes')->label('Catatan tindak lanjut')->placeholder('-'),
                        TextEntry::make('reviewer.name')->label('Ditinjau oleh')->placeholder('-'),
                        TextEntry::make('reviewed_at')->label('Ditinjau pada')->dateTime('d M Y H:i')->placeholder('-'),
                    ]),
                Section::make('Pembayaran dari BTN')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('session.external_order_id')->label('Nomor VA')->copyable(),
                        TextEntry::make('paid_amount')
                            ->label('Nominal dibayar')
                            ->state(fn (PaymentGatewayCallbackEvent $record): mixed => data_get($record->payload, 'paidAmount.value'))
                            ->money('IDR', locale: 'id'),
                        TextEntry::make('payload.trxDateTime')->label('Waktu bayar')->placeholder('-'),
                        TextEntry::make('payment_request_id')->label('Payment Request ID')->copyable(),
                        TextEntry::make('external_trx_id')->label('trxId')->copyable(),
                        TextEntry::make('payload.referenceNo')->label('No. Referensi BTN')->placeholder('-'),
                        TextEntry::make('created_at')->label('Callback diterima')->dateTime('d M Y H:i:s'),
                    ]),
                Section::make('Transaksi Terkait')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('session.member.full_name')->label('Anggota')->placeholder('-'),
                        TextEntry::make('session.member.member_number')->label('Nomor anggota')->placeholder('-'),
                        TextEntry::make('payable')
                            ->label('Transaksi')
                            ->state(fn (PaymentGatewayCallbackEvent $record): string => PaymentGatewayCallbackEventResource::payableLabel($record)),
                        TextEntry::make('payable_status')
                            ->label('Status transaksi')
                            ->badge()
                            ->state(fn (PaymentGatewayCallbackEvent $record): string => ($payable = $record->session?->payable)
                                ? (string) app(PaymentGatewayService::class)->payableStatus($payable)
                                : 'tidak ditemukan'),
                        TextEntry::make('session.status')->label('Status VA')->badge(),
                        TextEntry::make('session.expired_at')->label('VA kedaluwarsa')->dateTime('d M Y H:i')->placeholder('-'),
                    ]),
            ]);
    }
}
