<?php

namespace App\Filament\Resources\ExpenseReports\Tables;

use App\Filament\Exports\ExpenseReportExporter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExpenseReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('transaction_date', 'desc')
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('reference_number')
                    ->label('No. Referensi')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('reference_type')
                    ->label('Kategori Pengeluaran')
                    ->searchable()
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'loan' => 'warning',
                        'saving_withdrawal' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): ?string => match ($state) {
                        'loan' => 'heroicon-o-credit-card',
                        'saving_withdrawal' => 'heroicon-o-minus-circle',
                        default => 'heroicon-o-arrow-trending-down',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'loan' => 'Pencairan Pinjaman',
                        'saving_withdrawal' => 'Penarikan Simpanan',
                        default => ucfirst(str_replace('_', ' ', $state)),
                    }),
                TextColumn::make('description')
                    ->label('Keterangan')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('outflow')
                    ->label('Jumlah Pengeluaran')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignRight()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('idr', decimalPlaces: 0)
                            ->label('Total Pengeluaran'),
                    ]),
                TextColumn::make('posted_at')
                    ->label('Tanggal Posting')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('transaction_date')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from')
                            ->label('Dari Tanggal')
                            ->default(now()->startOfMonth()),
                        \Filament\Forms\Components\DatePicker::make('to')
                            ->label('Sampai Tanggal')
                            ->default(now()->endOfMonth()),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                            ->when($data['to'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '<=', $d));
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = 'Dari: ' . \Carbon\Carbon::parse($data['from'])->format('d M Y');
                        }
                        if ($data['to'] ?? null) {
                            $indicators[] = 'Sampai: ' . \Carbon\Carbon::parse($data['to'])->format('d M Y');
                        }
                        return $indicators;
                    }),
                SelectFilter::make('reference_type')
                    ->label('Kategori')
                    ->options([
                        'loan' => 'Pencairan Pinjaman',
                        'saving_withdrawal' => 'Penarikan Simpanan',
                    ]),
                SelectFilter::make('payment_method_id')
                    ->relationship('paymentMethod', 'name')
                    ->label('Metode Pembayaran'),
                SelectFilter::make('member_id')
                    ->relationship('member', 'full_name')
                    ->label('Anggota')
                    ->searchable(),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ExpenseReportExporter::class)
                    ->label('Export Excel')
                    ->icon('heroicon-m-arrow-up-tray')
                    ->color('success'),
            ])
            ->recordActions([
                // No record actions for read-only report
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->exporter(ExpenseReportExporter::class)
                        ->label('Export Excel Selected')
                        ->icon('heroicon-m-arrow-up-tray'),
                ]),
            ]);
    }
}

