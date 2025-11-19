<?php

namespace App\Filament\Resources\ProgramAccounts\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Actions\BulkActionGroup;
use App\Models\ProgramPackage;

class ProgramAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('account_number')
                    ->label('No. Rekening')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->icon(Heroicon::Hashtag),
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->searchable()
                    ->sortable()
                    ->icon(Heroicon::User),
                TextColumn::make('programPackage.programType.name')
                    ->label('Jenis Program')
                    ->badge()
                    ->color('info')
                    ->icon(Heroicon::Banknotes)
                    ->sortable(),
                TextColumn::make('programPackage.name')
                    ->label('Paket')
                    ->searchable()
                    ->sortable()
                    ->limit(30),
                TextColumn::make('programPackageVariant.name')
                    ->label('Varian')
                    ->badge()
                    ->color('warning')
                    ->toggleable()
                    ->placeholder('-'),
                TextColumn::make('target_amount')
                    ->label('Target')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('progress_percentage')
                    ->label('Progress')
                    ->formatStateUsing(fn($state) => number_format($state, 1) . '%')
                    ->badge()
                    ->color(fn($state) => match (true) {
                        $state >= 100 => 'success',
                        $state >= 50 => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn($state) => $state >= 100 ? Heroicon::CheckCircle : null)
                    ->sortable(),
                TextColumn::make('tenor_months')
                    ->label('Tenor')
                    ->formatStateUsing(fn($state) => "{$state} bulan")
                    ->sortable(),
                TextColumn::make('monthly_deposit')
                    ->label('Setoran/Bulan')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'saving' => 'gray',
                        'target_reached' => 'success',
                        'booking_requested' => 'warning',
                        'booking_processed' => 'info',
                        'booking_completed' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn($state) => match ($state) {
                        'saving' => 'Sedang Menabung',
                        'target_reached' => 'Target Tercapai',
                        'booking_requested' => 'Booking Dipesan',
                        'booking_processed' => 'Booking Diproses',
                        'booking_completed' => 'Booking Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->icon(fn($state) => match ($state) {
                        'target_reached' => Heroicon::CheckCircle,
                        'booking_completed' => Heroicon::CheckBadge,
                        'cancelled' => Heroicon::XCircle,
                        default => null,
                    })
                    ->sortable(),
                TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('end_date')
                    ->label('Selesai')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('booking_number')
                    ->label('No. Booking')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->multiple()
                    ->options([
                        'saving' => 'Sedang Menabung',
                        'target_reached' => 'Target Tercapai',
                        'booking_requested' => 'Booking Dipesan',
                        'booking_processed' => 'Booking Diproses',
                        'booking_completed' => 'Booking Selesai',
                        'cancelled' => 'Dibatalkan',
                    ]),
                SelectFilter::make('program_package_id')
                    ->label('Paket Program')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->relationship('programPackage', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()
                        ->color('warning'),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
