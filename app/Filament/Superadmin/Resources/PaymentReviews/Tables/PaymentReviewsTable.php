<?php

namespace App\Filament\Superadmin\Resources\PaymentReviews\Tables;

use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use App\Models\PaymentGatewayCallbackEvent;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PaymentReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Diterima')
                    ->dateTime('d M Y H:i')
                    ->description(fn (PaymentGatewayCallbackEvent $record): ?string => $record->needsReview()
                        ? 'Menunggu '.$record->created_at->diffForHumans(syntax: true)
                        : null)
                    ->sortable(),
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('session.member.full_name')
                    ->label('Anggota')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('session.external_order_id')
                    ->label('Nomor VA')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('paid_amount')
                    ->label('Nominal')
                    ->state(fn (PaymentGatewayCallbackEvent $record): ?float => is_numeric(data_get($record->payload, 'paidAmount.value'))
                        ? (float) data_get($record->payload, 'paidAmount.value')
                        : null)
                    ->money('IDR', locale: 'id'),
                TextColumn::make('payable')
                    ->label('Transaksi')
                    ->state(fn (PaymentGatewayCallbackEvent $record): string => PaymentGatewayCallbackEventResource::payableLabel($record)),
                TextColumn::make('review_reason')
                    ->label('Alasan')
                    ->wrap()
                    ->limit(80)
                    ->toggleable(),
                TextColumn::make('review_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => PaymentGatewayCallbackEventResource::reviewStatusLabel($state))
                    ->color(fn (?string $state): string => PaymentGatewayCallbackEventResource::reviewStatusColor($state)),
                TextColumn::make('reviewer.name')
                    ->label('Ditinjau Oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('review_status')
                    ->label('Status')
                    ->options([
                        PaymentGatewayCallbackEvent::REVIEW_PENDING => 'Perlu Ditinjau',
                        PaymentGatewayCallbackEvent::REVIEW_SETTLED => 'Di-settle',
                        PaymentGatewayCallbackEvent::REVIEW_REFUNDED => 'Direfund',
                        PaymentGatewayCallbackEvent::REVIEW_DISMISSED => 'Ditutup',
                    ]),
                SelectFilter::make('cooperative_id')
                    ->label('Koperasi')
                    ->relationship('cooperative', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'asc')
            ->emptyStateHeading('Tidak ada pembayaran yang perlu ditinjau');
    }
}
