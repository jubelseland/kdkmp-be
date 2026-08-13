<?php

namespace App\Filament\Resources\PosTransactions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class PosTransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('transaction_number')
                    ->label('No. Transaksi')
                    ->badge(),
                TextEntry::make('customer_name')
                    ->label('Nama Pelanggan')
                    ->placeholder('-')
                    ->badge()
                    ->icon('heroicon-o-user'),
                TextEntry::make('member.member_number')
                    ->label('No. Anggota')
                    ->placeholder('-')
                    ->badge()
                    ->icon('heroicon-o-identification'),
                TextEntry::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->badge(),
                TextEntry::make('subtotal')
                    ->label('Subtotal')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-'),
                TextEntry::make('discount_amount')
                    ->label('Diskon')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->visible(fn($record) => (float) ($record->discount_amount ?? 0) > 0),
                TextEntry::make('discount_percentage')
                    ->label('Diskon %')
                    ->suffix('%')
                    ->placeholder('-')
                    ->visible(fn($record) => (float) ($record->discount_amount ?? 0) > 0),
                TextEntry::make('total_amount')
                    ->label('Total bayar')
                    ->money('IDR', decimalPlaces: 0)
                    ->weight(FontWeight::Bold),
                TextEntry::make('cashier.name')
                    ->label('Nama Kasir')
                    ->badge()
                    ->icon('heroicon-o-user'),
                TextEntry::make('created_at')
                    ->label('Tanggal Transaksi')
                    ->dateTime('d M Y H:i:s')
                    ->badge(),
            ])->columns(6);
    }
}
