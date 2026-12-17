<?php

namespace App\Filament\Resources\MemberReceivables\Schemas;

use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class MemberReceivableInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Tagihan')
                    ->columns(2)
                    ->components([
                        TextEntry::make('member.full_name')->label('Anggota'),
                        TextEntry::make('member.member_number')->label('No. anggota'),
                        TextEntry::make('posTransaction.transaction_number')->label('No. transaksi'),
                        TextEntry::make('transaction_date')->label('Tanggal belanja')->date('d M Y'),
                        TextEntry::make('due_date')->label('Jatuh tempo')->date('d M Y'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (MemberReceivable $record): string => $record->displayStatus())
                            ->formatStateUsing(fn (string $state): string => MemberReceivable::statusLabels()[$state] ?? $state),
                        TextEntry::make('overLimitApprover.name')
                            ->label('Disetujui lewat limit oleh')
                            ->visible(fn (MemberReceivable $record): bool => $record->over_limit_approved_by !== null),
                        TextEntry::make('over_limit_reason')
                            ->label('Alasan lewat limit')
                            ->visible(fn (MemberReceivable $record): bool => filled($record->over_limit_reason)),
                    ]),
                Section::make('Jumlah')
                    ->columns(1)
                    ->components([
                        TextEntry::make('amount')->label('Tagihan')->money('IDR', decimalPlaces: 0),
                        TextEntry::make('paid_amount')->label('Dibayar')->money('IDR', decimalPlaces: 0),
                        TextEntry::make('outstanding_amount')->label('Sisa')->money('IDR', decimalPlaces: 0)->weight(FontWeight::Bold),
                    ]),
                Section::make('Pembayaran')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('allocations')
                            ->hiddenLabel()
                            ->placeholder('Belum ada pembayaran.')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('payment.payment_number')->label('No. bayar'),
                                TextEntry::make('payment.paid_at')->label('Tanggal')->dateTime('d M Y H:i'),
                                TextEntry::make('payment.method')
                                    ->label('Metode')
                                    ->formatStateUsing(fn (?string $state): string => MemberReceivablePayment::methodLabels()[$state] ?? '-'),
                                TextEntry::make('amount')
                                    ->label('Jumlah')
                                    ->money('IDR', decimalPlaces: 0)
                                    ->helperText(fn ($record): ?string => $record->released_at ? 'Dilepas '.$record->released_at->format('d/m/Y H:i') : null),
                            ]),
                    ]),
                Section::make('Pembatalan / hapus buku')
                    ->columnSpanFull()
                    ->columns(3)
                    ->visible(fn (MemberReceivable $record): bool => in_array($record->status, [MemberReceivable::STATUS_CANCELLED, MemberReceivable::STATUS_WRITTEN_OFF], true))
                    ->components([
                        TextEntry::make('cancelled_at')->label('Dibatalkan')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('cancelledBy.name')->label('Oleh')->placeholder('-'),
                        TextEntry::make('cancel_reason')->label('Alasan')->placeholder('-'),
                        TextEntry::make('written_off_at')->label('Dihapus buku')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('writtenOffBy.name')->label('Oleh')->placeholder('-'),
                        TextEntry::make('write_off_decision_ref')->label('Keputusan pengurus')->placeholder('-'),
                        TextEntry::make('write_off_reason')->label('Alasan hapus buku')->placeholder('-')->columnSpanFull(),
                    ]),
            ]);
    }
}
