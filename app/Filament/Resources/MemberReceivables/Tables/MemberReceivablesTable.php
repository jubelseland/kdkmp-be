<?php

namespace App\Filament\Resources\MemberReceivables\Tables;

use App\Filament\Resources\MemberReceivables\Actions\WriteOffReceivableAction;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Models\MemberReceivable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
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
                    ->searchable(),
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('due_date')
                    ->label('Jatuh tempo')
                    ->date('d M Y')
                    ->color(fn (MemberReceivable $record): ?string => $record->isOverdue() ? 'danger' : null)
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
                        MemberReceivable::STATUS_OPEN => $query->open()->whereDate('due_date', '>=', today()),
                        default => $query->where('status', $data['value']),
                    }),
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
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('transaction_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('transaction_date', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('card')
                    ->label('Kartu piutang')
                    ->icon('heroicon-o-identification')
                    ->url(fn (MemberReceivable $record): string => MemberReceivableResource::getUrl('card', ['member' => $record->member_id])),
                WriteOffReceivableAction::make(),
            ]);
    }
}
