<?php

namespace App\Filament\Resources\MemberReceivablePayments\Tables;

use App\Filament\Resources\MemberReceivablePayments\Actions\CancelPaymentAction;
use App\Filament\Resources\MemberReceivablePayments\Actions\ConfirmPaymentAction;
use App\Filament\Resources\MemberReceivablePayments\Actions\PrintPaymentReceiptAction;
use App\Filament\Support\RowActions;
use App\Models\MemberReceivablePayment;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MemberReceivablePaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['member', 'receiver', 'canceller']))
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('payment_number')
                    ->label('No.')
                    ->searchable(),
                TextColumn::make('paid_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->description(fn (MemberReceivablePayment $record): ?string => $record->member?->member_number)
                    ->searchable(['full_name', 'member_number']),
                TextColumn::make('direction')
                    ->label('Jenis')
                    ->formatStateUsing(fn (string $state): string => $state === MemberReceivablePayment::DIRECTION_REFUND ? 'Pengembalian' : 'Pelunasan')
                    ->badge()
                    ->color(fn (string $state): string => $state === MemberReceivablePayment::DIRECTION_REFUND ? 'warning' : 'gray'),
                TextColumn::make('method')
                    ->label('Metode')
                    ->formatStateUsing(fn (string $state): string => MemberReceivablePayment::methodLabels()[$state] ?? $state)
                    ->description(fn (MemberReceivablePayment $record): ?string => $record->reference),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MemberReceivablePayment::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        MemberReceivablePayment::STATUS_CONFIRMED => 'success',
                        MemberReceivablePayment::STATUS_PENDING => 'warning',
                        default => 'danger',
                    })
                    ->tooltip(fn (MemberReceivablePayment $record): ?string => $record->cancel_reason
                        ? "Dibatalkan {$record->canceller?->name}: {$record->cancel_reason}"
                        : null),
                TextColumn::make('receiver.name')
                    ->label('Petugas')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(MemberReceivablePayment::statusLabels()),
                SelectFilter::make('method')
                    ->label('Metode')
                    ->options(MemberReceivablePayment::methodLabels()),
                Filter::make('paid_at')
                    ->label('Tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDateFrom('paid_at', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDateUntil('paid_at', $date))),
            ])
            ->searchPlaceholder('Cari nomor pelunasan, nama, atau nomor anggota')
            ->persistFiltersInSession()
            ->emptyStateIcon('heroicon-o-banknotes')
            ->emptyStateHeading('Belum ada pelunasan')
            ->emptyStateDescription('Pelunasan muncul di sini setelah Anda menekan Terima pelunasan di kanan atas, atau dari tombol Pelunasan kredit di kasir.')
            // Titik tiga hanya bila ≥2 aksi tampil di baris; 1 aksi tampil langsung; 0 aksi tanpa tombol (RowActions).
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => ConfirmPaymentAction::make(),
                    fn (): Action => PrintPaymentReceiptAction::make(),
                    fn (): Action => CancelPaymentAction::make(),
                ]),
            ]);
    }
}
