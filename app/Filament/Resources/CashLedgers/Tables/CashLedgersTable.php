<?php

namespace App\Filament\Resources\CashLedgers\Tables;

use App\Filament\Exports\CashLedgerExporter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CashLedgersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('transaction_date', 'desc')
            ->modifyQueryUsing(function ($query) {
                $query->select('*')
                    ->selectRaw('SUM(inflow - outflow) OVER (PARTITION BY cooperative_id ORDER BY transaction_date, id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) as running_balance');
            })
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('reference_number')
                    ->label('No. Ref')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('reference_type')
                    ->label('Sumber')
                    ->searchable()
                    ->badge()
                    ->icon(fn(string $state): ?string => match ($state) {
                        'order' => 'heroicon-o-shopping-cart',
                        'loan' => 'heroicon-o-credit-card',
                        'loan_payment' => 'heroicon-o-credit-card',
                        'saving_transaction' => 'heroicon-o-banknotes',
                        'saving_withdrawal' => 'heroicon-o-minus-circle',
                        default => null,
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'order' => 'Transaksi Marketplace',
                        'loan' => 'Pinjaman',
                        'loan_payment' => 'Pembayaran Pinjaman',
                        'saving_transaction' => 'Transaksi Simpanan',
                        'saving_withdrawal' => 'Penarikan Simpanan',
                        default => $state,
                    }),
                TextColumn::make('description')
                    ->label('Keterangan')
                    ->wrap(),
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('inflow')
                    ->label('Debit')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignRight(),
                TextColumn::make('outflow')
                    ->label('Kredit')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignRight(),
                TextColumn::make('running_balance')
                    ->label('Saldo')
                    ->money('idr', decimalPlaces: 0)
                    ->alignRight(),
                TextColumn::make('status')
                    ->searchable()
                    ->badge()
                    ->colors([
                        'posted' => 'success',
                        'reversed' => 'danger',
                    ])
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('posted_by')
                    ->label('Dibuat Oleh')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('posted_at')
                    ->label('Dibuat Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reversed_by')
                    ->label('Dibatalkan Oleh')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reversed_at')
                    ->label('Dibatalkan Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('transaction_date')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from')->label('Dari'),
                        \Filament\Forms\Components\DatePicker::make('to')->label('Sampai'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                            ->when($data['to'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '<=', $d));
                    }),
                SelectFilter::make('reference_type')->label('Sumber')->options([
                    'order' => 'Order',
                    'loan' => 'Loan',
                    'loan_payment' => 'Loan Payment',
                    'saving_transaction' => 'Saving Transaction',
                    'saving_withdrawal' => 'Saving Withdrawal',
                ]),
                SelectFilter::make('status')->options([
                    'posted' => 'Posted',
                    'reversed' => 'Reversed',
                ]),
                SelectFilter::make('payment_method_id')->relationship('paymentMethod', 'name')->label('Metode'),
                SelectFilter::make('member_id')->relationship('member', 'full_name')->label('Anggota'),
            ])
            ->headerActions([
                ExportAction::make()->exporter(CashLedgerExporter::class)->label('Export Excel')->icon('heroicon-m-arrow-up-tray'),
            ])
            ->recordActions([
                // ViewAction::make(),
                // EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()->exporter(CashLedgerExporter::class)->label('Export Excel Selected')->icon('heroicon-m-arrow-up-tray'),
                    // DeleteBulkAction::make(),
                    // ForceDeleteBulkAction::make(),
                    // RestoreBulkAction::make(),
                ]),
            ]);
    }
}
