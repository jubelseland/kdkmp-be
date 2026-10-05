<?php

namespace App\Filament\Resources\ProgramAccounts\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'programTransactions';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Riwayat Transaksi';
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('reference_number')
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Nomor Referensi')
                    ->weight('bold')
                    ->color('primary')
                    ->copyable()
                    ->copyMessage('Nomor referensi disalin!')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'deposit' => 'Setoran',
                        'withdrawal' => 'Penarikan',
                        'booking' => 'Booking',
                        'refund' => 'Pengembalian',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'deposit' => 'success',
                        'withdrawal' => 'warning',
                        'booking' => 'info',
                        'refund' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn ($state) => match ($state) {
                        'deposit' => 'heroicon-o-arrow-down-circle',
                        'withdrawal' => 'heroicon-o-arrow-up-circle',
                        'booking' => 'heroicon-o-ticket',
                        'refund' => 'heroicon-o-arrow-uturn-left',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR', decimalPlaces: 0)
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('balance_before')
                    ->label('Saldo Sebelum')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('balance_after')
                    ->label('Saldo Sesudah')
                    ->money('IDR', decimalPlaces: 0)
                    ->weight('medium')
                    ->color('success')
                    ->sortable(),

                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->badge()
                    ->color('info')
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('confirmation_status')
                    ->label('Status Konfirmasi')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'Menunggu',
                        'confirmed' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->icon(fn ($state) => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'confirmed' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'cancelled' => 'heroicon-o-arrow-uturn-left',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->sortable(),

                TextColumn::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('processedBy.name')
                    ->label('Diproses Oleh')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
            SelectFilter::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->options([
                        'deposit' => 'Setoran',
                        'withdrawal' => 'Penarikan',
                        'booking' => 'Booking',
                        'refund' => 'Pengembalian',
                    ]),
            SelectFilter::make('confirmation_status')
                    ->label('Status Konfirmasi')
                    ->options([
                        'pending' => 'Menunggu',
                        'confirmed' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                    ]),
        ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada transaksi')
            ->emptyStateDescription('Riwayat transaksi akan muncul di sini setelah ada pembayaran.')
            ->emptyStateIcon('heroicon-o-banknotes');
    }
}
