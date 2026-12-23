<?php

namespace App\Filament\Resources\LoanPayments\Tables;

use App\Filament\Resources\LoanPayments\Actions\ApprovePaymentAction;
use App\Filament\Resources\LoanPayments\Actions\RejectPaymentAction;
use App\Models\PaymentMethod;
use App\Support\LockedRecordsBulkDelete;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LoanPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('No. Referensi')
                    ->sortable()
                    ->searchable()
                    ->copyable(),

                TextColumn::make('loan.loan_number')
                    ->label('ID Pinjaman')
                    ->sortable()
                    ->searchable()
                    ->copyable(),

                TextColumn::make('loan.member.full_name')
                    ->label('Anggota')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('loanSchedule.installment_number')
                    ->label('Angsuran Ke')
                    ->sortable()
                    ->formatStateUsing(fn ($state) => $state ? "Angsuran ke-{$state}" : '-'),

                TextColumn::make('amount')
                    ->alignEnd()
                    ->label('Jumlah Pembayaran')
                    ->sortable()
                    ->searchable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->weight('bold'),

                TextColumn::make('principal_payment')
                    ->alignEnd()
                    ->label('Pokok')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),

                TextColumn::make('interest_payment')
                    ->alignEnd()
                    ->label('Bunga')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),

                TextColumn::make('late_fee_payment')
                    ->alignEnd()
                    ->label('Denda')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),

                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('payment_date')
                    ->label('Tanggal Pembayaran')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'confirmed' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'cancelled' => 'heroicon-o-arrow-uturn-left',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Menunggu',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->sortable(),

                TextColumn::make('processedBy.name')
                    ->label('Diproses Oleh')
                    ->placeholder('Belum diproses')
                    ->sortable(),

                TextColumn::make('processed_at')
                    ->label('Tanggal Diproses')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum diproses')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->searchable()
                    ->options([
                        'pending' => 'Menunggu',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                    ]),

                SelectFilter::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->searchable()
                    ->options(PaymentMethod::query()->exceptInternalMethods()->exceptDisabledGateway()->orderBy('name')->pluck('name', 'id')),

                Filter::make('payment_date')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari Tanggal'),
                        DatePicker::make('until')
                            ->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDateFrom('payment_date', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDateUntil('payment_date', $date),
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    ApprovePaymentAction::make(),
                    RejectPaymentAction::make(),
                ]),
                // EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ApprovePaymentAction::makeBulk(),
                    DeleteBulkAction::make()->using(LockedRecordsBulkDelete::using()),
                    ForceDeleteBulkAction::make()->using(LockedRecordsBulkDelete::using(force: true)),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
