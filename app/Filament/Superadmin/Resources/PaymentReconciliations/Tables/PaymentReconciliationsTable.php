<?php

namespace App\Filament\Superadmin\Resources\PaymentReconciliations\Tables;

use App\Filament\Superadmin\Resources\PaymentReconciliations\PaymentReconciliationResource;
use App\Models\PaymentGatewayReconciliation;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PaymentReconciliationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reconciliation_date')
                    ->label('Tanggal Transaksi')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => PaymentReconciliationResource::statusLabel($state))
                    ->color(fn (?string $state): string => PaymentReconciliationResource::statusColor($state)),
                TextColumn::make('bank_count')->label('Di Laporan BTN')->numeric(),
                TextColumn::make('local_count')->label('Lunas di Sistem')->numeric(),
                TextColumn::make('matched_count')->label('Cocok')->numeric(),
                TextColumn::make('discrepancy_count')
                    ->label('Selisih')
                    ->numeric()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->weight(fn (int $state): ?string => $state > 0 ? 'bold' : null),
                TextColumn::make('reconciled_at')
                    ->label('Dijalankan')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        PaymentGatewayReconciliation::STATUS_MATCHED => 'Cocok',
                        PaymentGatewayReconciliation::STATUS_DISCREPANCY => 'Ada Selisih',
                        PaymentGatewayReconciliation::STATUS_FAILED => 'Gagal',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('reconciliation_date', 'desc')
            ->emptyStateHeading('Belum ada hasil rekonsiliasi')
            ->emptyStateDescription('Rekonsiliasi berjalan otomatis setiap hari pukul 02:00 untuk transaksi kemarin.');
    }
}
