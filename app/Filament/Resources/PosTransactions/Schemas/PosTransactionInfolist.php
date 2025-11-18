<?php

namespace App\Filament\Resources\PosTransactions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class PosTransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Transaksi POS')
                    ->tabs([
                        Tab::make('Informasi Transaksi')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                Section::make('Detail Transaksi')
                                    ->description('Informasi utama transaksi POS')
                                    ->icon('heroicon-o-receipt-refund')
                                    ->schema([
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('transaction_number')
                                                    ->label('Nomor Transaksi')
                                                    ->size('lg')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nomor transaksi disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),

                                                TextEntry::make('status')
                                                    ->label('Status')
                                                    ->badge()
                                                    ->formatStateUsing(fn($state) => match ($state) {
                                                        'completed' => 'Selesai',
                                                        'cancelled' => 'Dibatalkan',
                                                        'refunded' => 'Dikembalikan',
                                                        default => $state,
                                                    })
                                                    ->icon(fn($state) => match ($state) {
                                                        'completed' => 'heroicon-o-check-circle',
                                                        'cancelled' => 'heroicon-o-x-circle',
                                                        'refunded' => 'heroicon-o-arrow-uturn-left',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    })
                                                    ->color(fn($state) => match ($state) {
                                                        'completed' => 'success',
                                                        'cancelled' => 'danger',
                                                        'refunded' => 'warning',
                                                        default => 'gray',
                                                    }),

                                                TextEntry::make('transaction_date')
                                                    ->label('Tanggal Transaksi')
                                                    ->date('d M Y'),
                                            ]),

                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('store.name')
                                                    ->label('Toko')
                                                    ->icon('heroicon-o-building-storefront'),

                                                TextEntry::make('cooperative.name')
                                                    ->label('Koperasi')
                                                    ->icon('heroicon-o-building-office'),

                                                TextEntry::make('cashier.name')
                                                    ->label('Kasir')
                                                    ->icon('heroicon-o-user'),
                                            ]),

                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('member.full_name')
                                                    ->label('Anggota')
                                                    ->placeholder('-')
                                                    ->icon('heroicon-o-identification'),

                                                TextEntry::make('customer_name')
                                                    ->label('Nama Pelanggan')
                                                    ->placeholder('-')
                                                    ->icon('heroicon-o-user'),

                                                TextEntry::make('paymentMethod.name')
                                                    ->label('Metode Bayar')
                                                    ->placeholder('-')
                                                    ->icon('heroicon-o-credit-card'),
                                            ]),

                                        Grid::make(4)
                                            ->schema([
                                                TextEntry::make('subtotal')
                                                    ->label('Subtotal')
                                                    ->money('IDR')
                                                    ->weight('medium'),

                                                TextEntry::make('discount_amount')
                                                    ->label('Diskon')
                                                    ->money('IDR')
                                                    ->color('warning'),

                                                TextEntry::make('tax_amount')
                                                    ->label('Pajak')
                                                    ->money('IDR')
                                                    ->color('info'),

                                                TextEntry::make('total_amount')
                                                    ->label('Total')
                                                    ->money('IDR')
                                                    ->weight('bold')
                                                    ->color('success'),
                                            ]),

                                        TextEntry::make('notes')
                                            ->label('Catatan')
                                            ->placeholder('-')
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Informasi Anggota')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Section::make('Data Anggota')
                                    ->description('Informasi anggota transaksi (jika ada)')
                                    ->icon('heroicon-o-user-circle')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('member.full_name')
                                                    ->label('Nama Anggota')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nama anggota disalin!')
                                                    ->placeholder('-'),
                                                TextEntry::make('member.member_number')
                                                    ->label('Nomor Anggota')
                                                    ->badge()
                                                    ->color('info')
                                                    ->copyable()
                                                    ->copyMessage('Nomor anggota disalin!')
                                                    ->placeholder('-'),
                                            ]),
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('member.phone')
                                                    ->label('No. Telepon')
                                                    ->icon('heroicon-o-phone')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon disalin!')
                                                    ->placeholder('-'),
                                                TextEntry::make('member.user.email')
                                                    ->label('Email')
                                                    ->icon('heroicon-o-envelope')
                                                    ->copyable()
                                                    ->copyMessage('Email disalin!')
                                                    ->url(fn($record) => $record->member && $record->member->user ? "mailto:" . $record->member->user->email : null)
                                                    ->placeholder('-'),
                                            ]),
                                    ])
                                    ->collapsible(),
                            ]),

                        Tab::make('Item Transaksi')
                            ->icon('heroicon-o-shopping-bag')
                            ->schema([
                                Section::make('Detail Item')
                                    ->description('Daftar item yang dibeli')
                                    ->icon('heroicon-o-list-bullet')
                                    ->schema([
                                        RepeatableEntry::make('details')
                                            ->hiddenLabel()
                                            ->schema([
                                                Grid::make(5)
                                                    ->schema([
                                                        TextEntry::make('product_name')
                                                            ->label('Produk')
                                                            ->weight('bold'),

                                                        TextEntry::make('sku')
                                                            ->label('SKU')
                                                            ->placeholder('-'),

                                                        TextEntry::make('quantity')
                                                            ->label('Qty')
                                                            ->numeric(),

                                                        TextEntry::make('unit_price')
                                                            ->label('Harga Satuan')
                                                            ->money('IDR'),

                                                        TextEntry::make('discount_per_item')
                                                            ->label('Diskon/Item')
                                                            ->money('IDR'),
                                                    ]),

                                                Grid::make(2)
                                                    ->schema([
                                                        TextEntry::make('subtotal')
                                                            ->label('Subtotal')
                                                            ->money('IDR')
                                                            ->weight('bold')
                                                            ->color('success'),

                                                        TextEntry::make('profit')
                                                            ->label('Profit')
                                                            ->money('IDR')
                                                            ->color('primary'),
                                                    ]),
                                            ]),

                                        Section::make('Ringkasan Item')
                                            ->description('Ringkasan perhitungan item')
                                            ->icon('heroicon-o-clipboard-document-list')
                                            ->schema([
                                                TextEntry::make('items_summary')
                                                    ->label('Ringkasan Produk')
                                                    ->state(fn($record) => $record->details()->get()->map(function ($detail) {
                                                        $name = $detail->product_name ?? ($detail->product ? $detail->product->name : '-');
                                                        $qty = $detail->quantity;
                                                        $price = 'Rp ' . number_format((float) $detail->unit_price, 0, ',', '.');
                                                        $subtotal = 'Rp ' . number_format((float) $detail->subtotal, 0, ',', '.');
                                                        return "• {$name} x{$qty} @{$price} = {$subtotal}";
                                                    })->join("\n"))
                                                    ->columnSpanFull()
                                                    ->placeholder('Tidak ada item')
                                                    ->markdown()
                                                    ->prose(),
                                            ])
                                            ->collapsible(),
                                    ]),
                            ]),

                        Tab::make('Metode Pembayaran')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Section::make('Informasi Pembayaran')
                                    ->description('Detail metode dan jumlah pembayaran')
                                    ->icon('heroicon-o-banknotes')
                                    ->schema([
                                        TextEntry::make('paymentMethod.name')
                                            ->label('Metode Pembayaran')
                                            ->badge()
                                            ->color('primary')
                                            ->icon('heroicon-o-credit-card')
                                            ->placeholder('Belum dipilih'),

                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('cash_received')
                                                    ->label('Tunai Diterima')
                                                    ->money('IDR')
                                                    ->color('primary'),
                                                TextEntry::make('change_amount')
                                                    ->label('Kembalian')
                                                    ->money('IDR')
                                                    ->color('success'),
                                            ]),
                                    ])
                                    ->collapsible(),
                            ]),
                    ])->columnSpanFull(),
            ]);
    }
}