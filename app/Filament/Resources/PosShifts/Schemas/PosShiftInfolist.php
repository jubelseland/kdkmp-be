<?php

namespace App\Filament\Resources\PosShifts\Schemas;

use App\Models\PosShift;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class PosShiftInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Shift')
                    ->columns(2)
                    ->components([
                        TextEntry::make('cashier.name')
                            ->label('Kasir'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => $state === PosShift::STATUS_OPEN ? 'Terbuka' : 'Ditutup')
                            ->color(fn (string $state): string => $state === PosShift::STATUS_OPEN ? 'warning' : 'success'),
                        TextEntry::make('opened_at')
                            ->label('Dibuka')
                            ->dateTime('d M Y H:i'),
                        TextEntry::make('closed_at')
                            ->label('Ditutup')
                            ->dateTime('d M Y H:i')
                            ->placeholder('-'),
                        TextEntry::make('closer.name')
                            ->label('Ditutup oleh')
                            ->placeholder('-'),
                        TextEntry::make('store.name')
                            ->label('Toko'),
                        TextEntry::make('opening_note')
                            ->label('Catatan buka')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Kas laci')
                    ->description(fn (PosShift $record): ?string => $record->isOpen()
                        ? 'Shift masih terbuka; angka di bawah adalah posisi saat ini.'
                        : null)
                    ->columns(2)
                    ->components([
                        TextEntry::make('opening_cash')
                            ->label('Modal awal')
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('cash_sales')
                            ->label('Penjualan tunai')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['cash_sales'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('cash_refunds')
                            ->label('Uang retur shift lain')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['cash_refunds'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('receivable_cash_payments')
                            ->label('Pelunasan kredit anggota (tunai)')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['receivable_cash_payments'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('credit_sales')
                            ->label('Penjualan kredit anggota')
                            ->helperText('Tidak masuk laci.')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['credit_sales'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('expected_cash')
                            ->label('Uang seharusnya')
                            ->state(fn (PosShift $record): float => (float) ($record->expected_cash ?? $record->summary()['expected_cash'] ?? 0))
                            ->money('IDR', decimalPlaces: 0)
                            ->weight(FontWeight::Bold),
                        TextEntry::make('counted_cash')
                            ->label('Uang dihitung')
                            ->money('IDR', decimalPlaces: 0)
                            ->placeholder('-'),
                        TextEntry::make('cash_difference')
                            ->label('Selisih')
                            ->money('IDR', decimalPlaces: 0)
                            ->placeholder('-')
                            ->weight(FontWeight::Bold)
                            ->color(fn (PosShift $record): ?string => match (true) {
                                $record->cash_difference === null => null,
                                (float) $record->cash_difference < 0 => 'danger',
                                (float) $record->cash_difference > 0 => 'warning',
                                default => 'success',
                            }),
                        TextEntry::make('closing_note')
                            ->label('Catatan tutup')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Rekap penjualan')
                    ->columns(4)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('transaction_count')
                            ->label('Transaksi selesai')
                            ->state(fn (PosShift $record): int => (int) ($record->summary()['transaction_count'] ?? 0)),
                        TextEntry::make('refunded_count')
                            ->label('Retur')
                            ->state(fn (PosShift $record): int => (int) ($record->summary()['refunded_count'] ?? 0)),
                        TextEntry::make('gross_sales')
                            ->label('Total penjualan')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['gross_sales'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        TextEntry::make('discount_total')
                            ->label('Diskon')
                            ->state(fn (PosShift $record): float => (float) ($record->summary()['discount_total'] ?? 0))
                            ->money('IDR', decimalPlaces: 0),
                        RepeatableEntry::make('payment_methods')
                            ->label('Per metode bayar')
                            ->state(fn (PosShift $record): array => $record->summary()['payment_methods'] ?? [])
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                TextEntry::make('name')->label('Metode'),
                                TextEntry::make('count')->label('Transaksi'),
                                TextEntry::make('total')->label('Total')->money('IDR', decimalPlaces: 0),
                            ]),
                    ]),
            ]);
    }
}
