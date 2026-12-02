<?php

namespace App\Filament\Resources\SavingAccounts\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SavingAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn ($record) => $record->member?->member_number)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('savingType.name')
                    ->label('Jenis Simpanan')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('account_number')
                    ->label('No. Rekening')
                    ->searchable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_deposits')
                    ->label('Total Setoran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_withdrawals')
                    ->label('Total Penarikan')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
            ])
            // Filter jenis simpanan dihapus karena sudah ada sebagai tab di atas tabel. Aksi massal
            // dibuang: rekening berisi saldo anggota, jadi hapus hanya lewat halaman Ubah per rekening.
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                // EditAction::make(),
            ]);
    }
}
