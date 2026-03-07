<?php

namespace App\Filament\Resources\PosTransactions\Tables;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class PosTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('No. Transaksi')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('store.name')
                    ->label('Toko')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('member.member_number')
                    ->label('No. Anggota')
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('customer_name')
                    ->label('Nama Pelanggan')
                    ->placeholder('-')
                    ->searchable(),

                TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->sortable()
                    ->alignEnd()
                    ->weight('bold'),

                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('cashier.name')
                    ->label('Kasir')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn($state) => match ($state) {
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        'refunded' => 'Dikembalikan',
                        default => $state,
                    })
                    ->icon(fn($state) => match ($state) {
                        'completed' => 'heroicon-o-check-badge',
                        'cancelled' => 'heroicon-o-x-circle',
                        'refunded' => 'heroicon-o-arrow-uturn-left',
                        default => null,
                    })
                    ->color(fn($state) => match ($state) {
                        'completed' => 'success',
                        'cancelled' => 'danger',
                        'refunded' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('created_at')
                    ->label('Tanggal Transaksi')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                TextColumn::make('deleted_at')
                    ->label('Dihapus')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        'refunded' => 'Dikembalikan',
                    ]),

                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('mark_as_refunded')
                    ->label('Return')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn($record) => $record->status === 'completed')
                    ->form([
                        Textarea::make('refund_reason')
                            ->label('Alasan Return')
                            ->placeholder('Contoh: Barang rusak / salah input / transaksi dibatalkan pelanggan')
                            ->rows(4)
                            ->required()
                            ->maxLength(1000),
                    ])
                    ->modalHeading('Proses Return Transaksi POS')
                    ->modalDescription('Status transaksi akan diubah menjadi Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                    ->action(function ($record, array $data): void {
                        if ($record->status !== 'completed') {
                            Notification::make()
                                ->title('Aksi tidak valid')
                                ->body('Hanya transaksi dengan status selesai yang bisa diproses return.')
                                ->warning()
                                ->send();
                            return;
                        }

                        $reason = trim((string) ($data['refund_reason'] ?? ''));
                        $actor = Auth::user()?->name ?? 'System';
                        $timestamp = now()->format('d/m/Y H:i:s');
                        $refundNote = "[RETURN {$timestamp} oleh {$actor}] {$reason}";

                        $currentNotes = trim((string) ($record->notes ?? ''));
                        $newNotes = $currentNotes !== '' ? $currentNotes . PHP_EOL . $refundNote : $refundNote;

                        $record->update([
                            'status' => 'refunded',
                            'notes' => $newNotes,
                        ]);

                        Notification::make()
                            ->title('Return berhasil diproses')
                            ->body('Transaksi ditandai Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                            ->success()
                            ->send();
                    }),
                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
