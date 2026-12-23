<?php

namespace App\Filament\Resources\MemberReceivables\Tables;

use App\Filament\Resources\MemberReceivables\Actions\WriteOffReceivableAction;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Support\RowActions;
use App\Models\MemberReceivable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MemberReceivablesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['member', 'posTransaction']))
            ->defaultSort('transaction_date', 'desc')
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->description(fn (MemberReceivable $record): ?string => $record->member?->member_number)
                    ->searchable(['full_name', 'member_number']),
                TextColumn::make('posTransaction.transaction_number')
                    ->label('No. transaksi')
                    ->searchable()
                    ->placeholder('-')
                    ->color(fn (MemberReceivable $record): ?string => self::transactionUrl($record) ? 'primary' : null)
                    ->icon(fn (MemberReceivable $record): ?string => self::transactionUrl($record) ? 'heroicon-m-arrow-top-right-on-square' : null)
                    ->iconPosition('after')
                    ->tooltip(fn (MemberReceivable $record): ?string => self::transactionUrl($record) ? 'Buka detail transaksi kasir' : null)
                    // Tautan dibuat dari tenant dan ID transaksi, dan hanya ada bila pengguna boleh melihat transaksi tersebut.
                    ->url(fn (MemberReceivable $record): ?string => self::transactionUrl($record)),
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('due_date')
                    ->label('Jatuh tempo')
                    ->date('d M Y')
                    ->color(fn (MemberReceivable $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (MemberReceivable $record): ?string => $record->isOverdue()
                        ? 'Menunggak '.$record->due_date->startOfDay()->diffInDays(today()).' hari'
                        : null)
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Tagihan')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd(),
                TextColumn::make('paid_amount')
                    ->label('Dibayar')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('outstanding_amount')
                    ->label('Sisa')
                    ->money('IDR', decimalPlaces: 0)
                    ->weight('bold')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (MemberReceivable $record): string => $record->displayStatus())
                    ->formatStateUsing(fn (string $state): string => MemberReceivable::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'overdue' => 'danger',
                        MemberReceivable::STATUS_OPEN => 'warning',
                        MemberReceivable::STATUS_PAID => 'success',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(MemberReceivable::statusLabels())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'overdue' => $query->overdue(),
                        MemberReceivable::STATUS_OPEN => $query->open()->whereDateFrom('due_date', today()),
                        default => $query->where('status', $data['value']),
                    }),
                TernaryFilter::make('overdue')
                    ->label('Menunggak')
                    ->placeholder('Semua tagihan')
                    ->trueLabel('Hanya yang menunggak')
                    ->falseLabel('Belum menunggak')
                    ->queries(
                        true: fn (Builder $query) => $query->overdue(),
                        false: fn (Builder $query) => $query->open()->whereDateFrom('due_date', today()),
                        blank: fn (Builder $query) => $query,
                    ),
                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->relationship('member', 'full_name')
                    ->searchable(),
                Filter::make('transaction_date')
                    ->label('Tanggal belanja')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDateFrom('transaction_date', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDateUntil('transaction_date', $date))),
            ])
            // Tagihan menunggak diberi latar merah tipis agar langsung terlihat.
            ->recordClasses(fn (MemberReceivable $record): ?string => $record->isOverdue() ? 'bg-danger-50/60 dark:bg-danger-400/5' : null)
            ->searchPlaceholder('Cari nama anggota, nomor anggota, atau nomor transaksi')
            ->persistFiltersInSession()
            ->emptyStateIcon('heroicon-o-receipt-percent')
            ->emptyStateHeading('Belum ada tagihan kredit')
            ->emptyStateDescription('Tagihan muncul otomatis saat kasir menjual dengan metode Kredit anggota. Ubah pencarian atau filter bila Anda mencari tagihan tertentu.')
            // Titik tiga hanya bila ≥2 aksi tampil di baris; 1 aksi tampil langsung; 0 aksi tanpa tombol (RowActions).
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => ViewAction::make(),
                    fn (): Action => Action::make('card')
                        ->label('Kartu piutang')
                        ->icon('heroicon-o-identification')
                        ->url(fn (MemberReceivable $record): string => MemberReceivableResource::getUrl('card', ['member' => $record->member_id])),
                    fn (): Action => WriteOffReceivableAction::make(),
                ]),
            ]);
    }

    /**
     * Alamat detail transaksi kasir untuk tagihan ini, atau null. Dibuat dari tenant aktif dan ID transaksi.
     * Tidak ada tautan bila transaksinya milik koperasi lain atau pengguna tidak berhak melihat transaksi kasir.
     */
    private static function transactionUrl(MemberReceivable $record): ?string
    {
        $transaction = $record->posTransaction;
        $tenant = Filament::getTenant();

        if (! $transaction
            || (int) $transaction->cooperative_id !== (int) $record->cooperative_id
            || ($tenant && (int) $tenant->getKey() !== (int) $transaction->cooperative_id)
            || ! PosTransactionResource::canView($transaction)) {
            return null;
        }

        return PosTransactionResource::getUrl('view', ['record' => $transaction, 'dari' => 'piutang']);
    }
}
