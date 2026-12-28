<?php

namespace App\Filament\Resources\PosTransactions\Tables;

use App\Filament\Resources\PosTransactions\Actions\RefundPosTransactionAction;
use App\Models\PosTransaction;
use App\Services\Consignment\ConsignmentSaleService;
use App\Services\MemberCreditService;
use App\Services\PosReceiptPayloadBuilder;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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

                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable()
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('discount_amount')
                    ->label('Diskon')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable()
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format((float) $state, 0, ',', '.'))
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
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        'refunded' => 'Dikembalikan',
                        default => $state,
                    })
                    ->icon(fn ($state) => match ($state) {
                        'completed' => 'heroicon-o-check-badge',
                        'cancelled' => 'heroicon-o-x-circle',
                        'refunded' => 'heroicon-o-arrow-uturn-left',
                        default => null,
                    })
                    ->color(fn ($state) => match ($state) {
                        'completed' => 'success',
                        'cancelled' => 'danger',
                        'refunded' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('offline_uuid')
                    ->label('Asal')
                    ->badge()
                    ->state(fn (PosTransaction $record): ?string => $record->offline_uuid ? 'Offline' : null)
                    ->icon('heroicon-o-signal-slash')
                    ->color('warning')
                    ->tooltip(fn (PosTransaction $record): ?string => $record->offline_uuid
                        ? 'Dibuat di kasir offline'.($record->offline_number ? ' ('.$record->offline_number.')' : '')
                        : null)
                    ->placeholder('-'),

                TextColumn::make('review_note')
                    ->label('Tinjauan')
                    ->badge()
                    ->state(fn (PosTransaction $record): ?string => filled($record->review_note) ? 'Perlu ditinjau' : null)
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('danger')
                    ->tooltip(fn (PosTransaction $record): ?string => $record->review_note)
                    ->placeholder('-'),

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
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        'refunded' => 'Dikembalikan',
                    ]),

                Filter::make('offline')
                    ->label('Dibuat offline')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('offline_uuid')),

                Filter::make('needs_review')
                    ->label('Perlu ditinjau')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('review_note')),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('reprint_bluetooth')
                        ->label('Cetak ulang')
                        ->icon('heroicon-o-printer')
                        ->modalHeading('Cetak ulang struk (Bluetooth)')
                        ->modalWidth('md')
                        ->modalContent(fn (PosTransaction $record): View => view('filament.pos.reprint-bluetooth-modal', [
                            'payload' => PosReceiptPayloadBuilder::forBluetooth(
                                $record->loadMissing(['paymentMethod', 'details.product', 'store', 'cashier']),
                                Auth::user()?->name
                            ),
                        ]))
                        ->modalSubmitAction(false)
                        ->visible(fn (PosTransaction $record): bool => $record->details()->exists()),
                    RefundPosTransactionAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            try {
                                $records->each(fn (PosTransaction $record) => app(MemberCreditService::class)->assertSaleNotWrittenOff($record));
                            } catch (\RuntimeException $e) {
                                Notification::make()->title('Transaksi tidak dihapus')->body($e->getMessage())->danger()->send();
                                $action->halt();
                            }
                        }),
                    ForceDeleteBulkAction::make()
                        ->before(function (ForceDeleteBulkAction $action, Collection $records): void {
                            $blocked = $records->filter(fn (PosTransaction $record): bool => app(ConsignmentSaleService::class)->hasConsignedGoods($record));

                            if ($blocked->isNotEmpty()) {
                                Notification::make()
                                    ->title('Transaksi tidak dihapus permanen')
                                    ->body($blocked->pluck('transaction_number')->implode(', ').' memuat barang titipan anggota, jadi catatannya harus tetap ada.')
                                    ->danger()
                                    ->send();
                                $action->halt();
                            }
                        }),
                    RestoreBulkAction::make()
                        ->missingBulkProcessingFailureNotificationMessage(fn (int $failureCount): string => "{$failureCount} transaksi tidak dipulihkan. Biasanya karena stok barangnya atau saldo simpanannya sudah tidak cukup."),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
