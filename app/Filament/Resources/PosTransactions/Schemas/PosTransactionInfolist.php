<?php

namespace App\Filament\Resources\PosTransactions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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
