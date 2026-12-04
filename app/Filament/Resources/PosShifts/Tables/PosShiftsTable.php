<?php

namespace App\Filament\Resources\PosShifts\Tables;

use App\Filament\Resources\PosShifts\Actions\ForceClosePosShiftAction;
use App\Filament\Resources\PosShifts\Actions\PrintPosShiftReportAction;
use App\Models\PosShift;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PosShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['cashier', 'closer']))
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('opened_at')
                    ->label('Dibuka')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                TextColumn::make('cashier.name')
                    ->label('Kasir')
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === PosShift::STATUS_OPEN ? 'Terbuka' : 'Ditutup')
                    ->color(fn (string $state): string => $state === PosShift::STATUS_OPEN ? 'warning' : 'success'),

                TextColumn::make('closed_at')
                    ->label('Ditutup')
                    ->dateTime('d M Y H:i')
                    ->description(fn (PosShift $record): ?string => $record->closed_by && $record->closed_by !== $record->cashier_id
                        ? 'oleh '.$record->closer?->name
                        : null)
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('transaction_count')
                    ->label('Transaksi')
                    ->state(fn (PosShift $record): ?int => $record->closing_summary['transaction_count'] ?? null)
                    ->placeholder('-')
                    ->alignEnd(),

                TextColumn::make('gross_sales')
                    ->label('Penjualan')
                    ->state(fn (PosShift $record): ?float => $record->closing_summary['gross_sales'] ?? null)
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->alignEnd(),

                TextColumn::make('opening_cash')
                    ->label('Modal awal')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('expected_cash')
                    ->label('Uang seharusnya')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->alignEnd()
                    ->toggleable(),

                TextColumn::make('counted_cash')
                    ->label('Uang dihitung')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->alignEnd()
                    ->toggleable(),

                TextColumn::make('cash_difference')
                    ->label('Selisih')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->alignEnd()
                    ->weight('bold')
                    ->color(fn (PosShift $record): ?string => match (true) {
                        $record->cash_difference === null => null,
                        (float) $record->cash_difference < 0 => 'danger',
                        (float) $record->cash_difference > 0 => 'warning',
                        default => 'success',
                    })
                    ->tooltip(fn (PosShift $record): ?string => $record->closing_note)
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        PosShift::STATUS_OPEN => 'Terbuka',
                        PosShift::STATUS_CLOSED => 'Ditutup',
                    ]),

                SelectFilter::make('cashier_id')
                    ->label('Kasir')
                    ->relationship(
                        'cashier',
                        'name',
                        fn (Builder $query) => $query->where('cooperative_id', Filament::getTenant()?->getKey()),
                    )
                    ->searchable()
                    ->preload(),

                TernaryFilter::make('has_difference')
                    ->label('Selisih kas')
                    ->placeholder('Semua')
                    ->trueLabel('Ada selisih')
                    ->falseLabel('Sesuai')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('cash_difference')->where('cash_difference', '!=', 0),
                        false: fn (Builder $query) => $query->where('cash_difference', 0),
                    ),

                Filter::make('opened_at')
                    ->label('Tanggal buka')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('opened_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('opened_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
                PrintPosShiftReportAction::make(),
                ForceClosePosShiftAction::make(),
            ]);
    }
}
