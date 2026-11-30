<?php

namespace App\Filament\Resources\CourierWallets\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        $courierName = $ownerRecord->courier->name ?? 'Kurir';

        return "Riwayat Transaksi - {$courierName}";
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'credit' => 'Kredit (Masuk)',
                        'debit' => 'Debit (Keluar)',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'credit' => 'success',
                        'debit' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn ($state) => match ($state) {
                        'credit' => 'heroicon-o-arrow-down-circle',
                        'debit' => 'heroicon-o-arrow-up-circle',
                        default => null,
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

                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->searchable()
                    ->limit(50)
                    ->tooltip(fn ($record) => $record?->description ?? '')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('reference_type')
                    ->label('Tipe Referensi')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'order' => 'Pesanan',
                        'withdrawal' => 'Penarikan',
                        'adjustment' => 'Penyesuaian',
                        default => $state ?? '-',
                    })
                    ->color(fn ($state) => match ($state) {
                        'order' => 'info',
                        'withdrawal' => 'warning',
                        'adjustment' => 'gray',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('reference_id')
                    ->label('ID Referensi')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('order_number')
                    ->label('Nomor Pesanan')
                    ->getStateUsing(function ($record) {
                        if ($record && $record->reference_type === 'order') {
                            $order = $record->order();

                            return $order ? $order->order_number : null;
                        }

                        return null;
                    })
                    ->sortable(false)
                    ->visible(fn ($record) => $record && $record->reference_type === 'order')
                    ->url(function ($record) {
                        if ($record && $record->reference_type === 'order' && $record->reference_id) {
                            return route('filament.admin.resources.orders.view', ['record' => $record->reference_id]);
                        }

                        return null;
                    })
                    ->color('primary')
                    ->placeholder('-'),

                TextColumn::make('withdrawal_number')
                    ->label('Nomor Penarikan')
                    ->getStateUsing(function ($record) {
                        if ($record && $record->reference_type === 'withdrawal') {
                            $withdrawal = $record->withdrawal();

                            return $withdrawal ? $withdrawal->withdrawal_number : null;
                        }

                        return null;
                    })
                    ->sortable(false)
                    ->visible(fn ($record) => $record && $record->reference_type === 'withdrawal')
                    ->color('primary')
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label('Waktu Transaksi')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipe Transaksi')
                    ->options([
                        'credit' => 'Kredit (Masuk)',
                        'debit' => 'Debit (Keluar)',
                    ]),

                SelectFilter::make('reference_type')
                    ->label('Tipe Referensi')
                    ->options([
                        'order' => 'Pesanan',
                        'withdrawal' => 'Penarikan',
                        'adjustment' => 'Penyesuaian',
                    ]),

                Filter::make('created_at')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari'),
                        DatePicker::make('until')
                            ->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDateFrom('created_at', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDateUntil('created_at', $date));
                    }),
            ])
            ->recordActions([
                // ViewAction::make()
                //     ->label('Lihat Detail'),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada transaksi')
            ->emptyStateDescription('Riwayat transaksi wallet akan muncul di sini setelah ada kredit atau debit.')
            ->emptyStateIcon('heroicon-o-banknotes');
    }
}
