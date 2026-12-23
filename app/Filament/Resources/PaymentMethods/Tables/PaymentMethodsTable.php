<?php

namespace App\Filament\Resources\PaymentMethods\Tables;

use App\Enums\PaymentMode;
use App\Support\MediaUrl;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentMethodsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->exceptDisabledGateway())
            ->columns([
                ImageColumn::make('icon')
                    ->label('Logo')
                    ->placeholder('Tidak diisi')
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->icon)),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'cash' => 'success',
                        'bank_transfer' => 'info',
                        'virtual_account' => 'info',
                        'qris' => 'warning',
                        'ewallet' => 'primary',
                        'member_credit' => 'danger',
                        'saving_balance' => 'success',
                        'other' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cash' => 'Cash',
                        'bank_transfer' => 'Bank Transfer',
                        'virtual_account' => 'Virtual Account',
                        'qris' => 'QRIS',
                        'ewallet' => 'E-Wallet',
                        'member_credit' => 'Kredit anggota',
                        'saving_balance' => 'Saldo simpanan',
                        'other' => 'Lainnya',
                        default => $state,
                    })
                    ->searchable()
                    ->sortable(),
                TextColumn::make('payment_mode')
                    ->label('Mode')
                    ->badge()
                    ->color(fn (?PaymentMode $state): string => match ($state) {
                        PaymentMode::Automatic => 'success',
                        PaymentMode::Manual => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?PaymentMode $state): string => $state?->label() ?? 'Manual')
                    ->toggleable()
                    ->visible(fn (): bool => config('services.btn.va_enabled')),
                TextColumn::make('allowed_transaction_types')
                    ->label('Transaksi yang Diizinkan')
                    ->placeholder('Semua')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('requires_proof')
                    ->label('Bukti Pembayaran')
                    ->boolean(),
                ToggleColumn::make('is_active')
                    ->label('Status'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => self::normalizeAccountDetails($data)),
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => self::normalizeAccountDetails($data)),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalizeAccountDetails(array $data): array
    {
        $details = $data['account_details'] ?? [];

        if (is_string($details)) {
            $details = json_decode($details, true) ?? [];
        }

        if (! is_array($details)) {
            $details = [];
        }

        $data['account_details'] = $details;

        return $data;
    }
}
