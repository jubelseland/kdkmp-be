<?php

namespace App\Filament\Resources\ShuDistributions\Tables;

use App\Models\ShuDistribution;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShuDistributionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('shuPeriod.period_year')
                    ->label('Periode')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn(ShuDistribution $record) => $record->member->member_number)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('jasa_modal_amount')
                    ->label('Jasa Modal')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable(),
                TextColumn::make('jasa_usaha_amount')
                    ->label('Jasa Usaha')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable(),
                TextColumn::make('total_amount')
                    ->label('Total')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable()
                    ->color('success'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'pending' => 'gray',
                        'approved' => 'info',
                        'paid' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn($state) => match ($state) {
                        'pending' => 'Pending',
                        'approved' => 'Disetujui',
                        'paid' => 'Dibayar',
                        'cancelled' => 'Dibatalkan',
                        default => ucwords(str_replace('_', ' ', $state)),
                    })
                    ->sortable(),
                TextColumn::make('approved_at')
                    ->label('Disetujui')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approvedByUser.name')
                    ->label('Disetujui Oleh')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paid_at')
                    ->label('Dibayar')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paidByUser.name')
                    ->label('Dibayar Oleh')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('shu_period_id')
                    ->label('Periode SHU')
                    ->relationship('shuPeriod', 'period_year', fn($query) => $query->orderBy('period_year', 'desc')),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'paid' => 'Paid',
                        'cancelled' => 'Cancelled',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check-circle')
                    ->color('info')
                    ->requiresConfirmation()
                    ->visible(fn(ShuDistribution $record) => $record->canBeApproved())
                    ->action(function (ShuDistribution $record) {
                        try {
                            $record->update([
                                'status' => 'approved',
                                'approved_at' => now(),
                                'approved_by' => Auth::id(),
                            ]);

                            Notification::make()
                                ->title('Pembagian SHU disetujui')
                                ->body("Pembagian untuk {$record->member->full_name} telah disetujui.")
                                ->success()
                                ->send();
                        } catch (\Throwable $th) {
                            Log::error('Failed to approve SHU distribution', [
                                'distribution_id' => $record->id,
                                'message' => $th->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal menyetujui')
                                ->body($th->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('pay')
                    ->label('Bayar')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn(ShuDistribution $record) => $record->canBePaid())
                    ->action(function (ShuDistribution $record) {
                        try {
                            // Proses pencairan SHU ke Simpanan Sukarela
                            $payoutService = app(\App\Services\ShuPayoutService::class);
                            $transaction = $payoutService->payoutToVoluntarySavings($record);

                            // Update status distribusi
                            $record->update([
                                'status' => 'paid',
                                'paid_at' => now(),
                                'paid_by' => Auth::id(),
                            ]);

                            Notification::make()
                                ->title('Pembagian SHU dibayar')
                                ->body("Pembayaran untuk {$record->member->full_name} telah dicatat. Transaksi: {$transaction->reference_number}")
                                ->success()
                                ->send();
                        } catch (\Throwable $th) {
                            Log::error('Failed to pay SHU distribution', [
                                'distribution_id' => $record->id,
                                'message' => $th->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal membayar')
                                ->body($th->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('cancel')
                    ->label('Batal')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn(ShuDistribution $record) => $record->canBeCancelled())
                    ->action(function (ShuDistribution $record) {
                        try {
                            $record->update([
                                'status' => 'cancelled',
                            ]);

                            Notification::make()
                                ->title('Pembagian SHU dibatalkan')
                                ->body("Pembagian untuk {$record->member->full_name} telah dibatalkan.")
                                ->success()
                                ->send();
                        } catch (\Throwable $th) {
                            Log::error('Failed to cancel SHU distribution', [
                                'distribution_id' => $record->id,
                                'message' => $th->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal membatalkan')
                                ->body($th->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
