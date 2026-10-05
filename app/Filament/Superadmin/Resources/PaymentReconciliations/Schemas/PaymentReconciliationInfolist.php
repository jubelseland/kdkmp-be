<?php

namespace App\Filament\Superadmin\Resources\PaymentReconciliations\Schemas;

use App\Filament\Superadmin\Resources\PaymentReconciliations\PaymentReconciliationResource;
use App\Models\Cooperative;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaymentReconciliationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ringkasan')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('reconciliation_date')->label('Tanggal transaksi')->date('d M Y'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => PaymentReconciliationResource::statusLabel($state))
                            ->color(fn (?string $state): string => PaymentReconciliationResource::statusColor($state)),
                        TextEntry::make('reconciled_at')->label('Dijalankan')->dateTime('d M Y H:i'),
                        TextEntry::make('error')->label('Error')->placeholder('-')->color('danger'),
                        TextEntry::make('bank_count')->label('Di laporan BTN')->numeric(),
                        TextEntry::make('local_count')->label('Lunas di sistem')->numeric(),
                        TextEntry::make('matched_count')->label('Cocok')->numeric(),
                        TextEntry::make('discrepancy_count')->label('Selisih')->numeric(),
                    ]),
                Section::make('Detail Selisih')
                    ->columnSpanFull()
                    ->visible(fn ($record): bool => ! empty($record->discrepancies))
                    ->schema([
                        RepeatableEntry::make('discrepancies')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('type')
                                    ->label('Jenis')
                                    ->badge()
                                    ->color('warning')
                                    ->formatStateUsing(fn (?string $state): string => PaymentReconciliationResource::issueLabel($state)),
                                TextEntry::make('virtual_account_no')->label('Nomor VA')->copyable(),
                                TextEntry::make('amount')->label('Nominal')->money('IDR', locale: 'id'),
                                TextEntry::make('paid_at')->label('Waktu bayar')->dateTime('d M Y H:i')->placeholder('-'),
                                TextEntry::make('cooperative_id')
                                    ->label('Koperasi')
                                    ->formatStateUsing(fn ($state): string => Cooperative::query()->whereKey($state)->value('name') ?? '-')
                                    ->placeholder('-'),
                                TextEntry::make('session_id')->label('Session')->placeholder('-'),
                                TextEntry::make('resolved')
                                    ->label('Diselesaikan otomatis')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Ya' : 'Belum')
                                    ->color(fn ($state): string => $state ? 'success' : 'danger')
                                    ->placeholder('-'),
                                TextEntry::make('note')->label('Keterangan')->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }
}
