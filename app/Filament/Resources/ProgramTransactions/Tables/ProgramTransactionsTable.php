<?php

namespace App\Filament\Resources\ProgramTransactions\Tables;

use App\Filament\Resources\ProgramTransactions\Actions\ApproveProgramTransactionAction;
use App\Filament\Resources\ProgramTransactions\Actions\RejectProgramTransactionAction;
use App\Support\MediaUrl;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProgramTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Ref#')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('programAccount.account_number')
                    ->label('No. Rekening')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('programAccount.member.full_name')
                    ->label('Anggota')
                    ->searchable()
                    ->sortable()
                    ->limit(25),
                TextColumn::make('programAccount.programPackage.programType.name')
                    ->label('Jenis Program')
                    ->badge()
                    ->color('info')
                    ->icon(Heroicon::Banknotes)
                    ->sortable(),
                TextColumn::make('transaction_type')
                    ->label('Tipe')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'deposit' => 'success',
                        'withdrawal' => 'danger',
                        'booking' => 'warning',
                        'refund' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'deposit' => 'Setoran',
                        'withdrawal' => 'Penarikan',
                        'booking' => 'Booking',
                        'refund' => 'Refund',
                        default => ucfirst($state),
                    })
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->money('idr', decimalPlaces: 0)
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('confirmation_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'pending' => 'Menunggu',
                        'confirmed' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                        default => ucfirst($state),
                    })
                    ->sortable(),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->badge()
                    ->color('primary')
                    ->icon('heroicon-o-credit-card')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('processedBy.name')
                    ->label('Diproses Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('confirmation_status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu',
                        'confirmed' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                    ]),
                SelectFilter::make('transaction_type')
                    ->label('Tipe')
                    ->options([
                        'deposit' => 'Setoran',
                        'withdrawal' => 'Penarikan',
                        'booking' => 'Booking',
                        'refund' => 'Refund',
                    ]),
                Filter::make('transaction_date')
                    ->label('Rentang Tanggal')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari'),
                        DatePicker::make('until')
                            ->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('transaction_date', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('transaction_date', '<=', $date));
                    }),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('view-proof')
                        ->label('Bukti Transfer')
                        ->icon('heroicon-o-photo')
                        ->url(fn ($record) => MediaUrl::fromKey($record->transfer_proof), true)
                        ->openUrlInNewTab()
                        ->visible(fn ($record) => filled($record->transfer_proof)),
                    ViewAction::make()
                        ->label('Detail'),
                    ApproveProgramTransactionAction::make(),
                    RejectProgramTransactionAction::make(),
                    DeleteAction::make(),
                ]),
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
