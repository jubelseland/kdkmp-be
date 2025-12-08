<?php

namespace App\Filament\Resources\SavingObligations\Tables;

use App\Models\Member;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\BulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Filament\Notifications\Notification;

class SavingObligationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('member.member_number')
                    ->label('No. Anggota')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('savingType.name')
                    ->label('Jenis Simpanan')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('period_display')
                    ->label('Periode')
                    ->getStateUsing(function ($record) {
                        $months = [
                            1 => 'Jan',
                            2 => 'Feb',
                            3 => 'Mar',
                            4 => 'Apr',
                            5 => 'Mei',
                            6 => 'Jun',
                            7 => 'Jul',
                            8 => 'Agu',
                            9 => 'Sep',
                            10 => 'Okt',
                            11 => 'Nov',
                            12 => 'Des'
                        ];
                        return $months[$record->period_month] . ' ' . $record->period_year;
                    })
                    ->sortable(['period_year', 'period_month']),

                IconColumn::make('is_release')
                    ->label('Released')
                    ->boolean(),

                TextColumn::make('obligated_amount')
                    ->label('Jumlah Kewajiban')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('paid_amount')
                    ->label('Sudah Dibayar')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->label('Sisa')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn(string $state): ?string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-circle',
                        default => null,
                    })
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'paid',
                        'danger' => 'overdue',
                    ])
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                    }),

                TextColumn::make('paid_off_date')
                    ->label('Tanggal Pembayaran')
                    ->placeholder('Belum dibayar')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                    ])
                    ->multiple(),

                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->options(
                        Member::query()
                            ->where('membership_status', 'active')
                            ->orderBy('full_name')
                            ->pluck('full_name', 'id')
                            ->toArray()
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->searchable()
                    ->options(function () {
                        $years = [];
                        $currentYear = now()->year;
                        for ($i = $currentYear - 2; $i <= $currentYear + 2; $i++) {
                            $years[$i] = $i;
                        }
                        return $years;
                    })
                    ->multiple(),

                SelectFilter::make('period_month')
                    ->label('Bulan')
                    ->searchable()
                    ->options([
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                    ])
                    ->multiple(),

                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')
                            ->label('Dibuat dari'),
                        DatePicker::make('created_until')
                            ->label('Dibuat sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'],
                                fn(Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'],
                                fn(Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),

                TrashedFilter::make(),
            ],  layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('release')
                        ->label('Release ke Anggota')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->requiresConfirmation()
                        ->modalHeading('Release Kewajiban ke Anggota')
                        ->modalDescription('Apakah Anda yakin ingin merilis kewajiban yang dipilih agar terlihat oleh anggota?')
                        ->action(function ($records) {
                            $records->each(function ($record) {
                                $record->update(['is_release' => true]);

                                // Send notification to member about new obligation
                                \App\Services\NotificationService::notifyMemberObligationReleased($record->member, $record);
                            });

                            Notification::make()
                                ->title('Release Berhasil')
                                ->body($records->count() . ' kewajiban berhasil dirilis ke anggota')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('unrelease')
                        ->label('Sembunyikan dari Anggota')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Sembunyikan Kewajiban dari Anggota')
                        ->modalDescription('Apakah Anda yakin ingin menyembunyikan kewajiban yang dipilih dari anggota?')
                        ->action(function ($records) {
                            $records->each(function ($record) {
                                $record->update(['is_release' => false]);
                            });

                            Notification::make()
                                ->title('Unrelease Berhasil')
                                ->body($records->count() . ' kewajiban berhasil disembunyikan dari anggota')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('mark_paid')
                        ->label('Tandai sebagai Lunas')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Tandai Kewajiban sebagai Lunas')
                        ->modalDescription('Apakah Anda yakin ingin menandai kewajiban yang dipilih sebagai lunas? Status akan diubah menjadi "lunas" dan tanggal lunas akan diset')
                        ->action(function ($records) {
                            // Validasi: cek apakah ada kewajiban yang sudah lunas
                            $paidRecords = $records->filter(fn($record) => $record->status === 'paid');

                            if ($paidRecords->count() > 0) {
                                Notification::make()
                                    ->title('Gagal Update Status')
                                    ->body('Tidak bisa menandai kewajiban sebagai lunas karena ada ' . $paidRecords->count() . ' kewajiban yang sudah lunas. Silakan pilih hanya kewajiban yang belum lunas!')
                                    ->danger()
                                    ->send();
                                return;
                            }

                            // Validasi: hanya kewajiban yang sudah di-release yang bisa di-set lunas
                            $unreleasedRecords = $records->filter(fn($record) => !$record->is_release);

                            if ($unreleasedRecords->count() > 0) {
                                Notification::make()
                                    ->title('Gagal Update Status')
                                    ->body('Tidak bisa menandai kewajiban sebagai lunas karena ada ' . $unreleasedRecords->count() . ' kewajiban yang belum dirilis. Silakan rilis terlebih dahulu!')
                                    ->danger()
                                    ->send();
                                return;
                            }

                            $records->each(function ($record) {
                                // Load savingType relationship if not loaded
                                if (!$record->relationLoaded('savingType')) {
                                    $record->load('savingType');
                                }

                                // Update kewajiban
                                $record->update([
                                    'status' => 'paid',
                                    'paid_off_date' => now(),
                                    'remaining_amount' => 0,
                                ]);

                                // Auto-create transaksi pembayaran kewajiban
                                $savingAccount = $record->member->savingAccounts()
                                    ->where('saving_type_id', $record->saving_type_id)
                                    ->first();

                                if ($savingAccount) {
                                    // Cari payment method default untuk cooperative ini
                                    $paymentMethod = \App\Models\PaymentMethod::where('cooperative_id', $record->cooperative_id)
                                        ->where('is_active', true)
                                        ->orderBy('created_at')
                                        ->first();

                                    // Jika tidak ada payment method, skip transaksi
                                    if (!$paymentMethod) {
                                        Notification::make()
                                            ->title('Gagal Create Transaksi')
                                            ->body('Tidak ada metode pembayaran yang aktif untuk koperasi ini. Silakan tambahkan metode pembayaran terlebih dahulu!')
                                            ->danger()
                                            ->send();
                                        return; // Stop processing untuk record ini
                                    }

                                    // Generate reference number
                                    $referenceNumber = 'TRX' . date('dmY') . strtoupper(substr(md5(uniqid()), 0, 4));

                                    // Determine transaction type based on saving type
                                    $savingTypeName = $record->savingType->name ?? '';
                                    $transactionType = self::getTransactionTypeFromSavingType($savingTypeName);

                                    // Create transaction
                                    \App\Models\SavingTransaction::create([
                                        'reference_number' => $referenceNumber,
                                        'transaction_type' => $transactionType, // Ditentukan dari saving type (pokok/wajib/sukarela)
                                        'transaction_date' => now(),
                                        'amount' => $record->obligated_amount,
                                        'saving_account_id' => $savingAccount->id,
                                        'saving_obligation_id' => $record->id, // Link ke kewajiban
                                        'payment_method_id' => $paymentMethod->id, // Payment method dari cooperative
                                        'cooperative_id' => $record->cooperative_id,
                                        'confirmation_status' => 'confirmed', // Langsung confirmed karena admin yang set
                                        'balance_before' => $savingAccount->balance,
                                        'balance_after' => $savingAccount->balance + $record->obligated_amount,
                                        'processed_by' => Auth::id(),
                                        'description' => 'Pembayaran kewajiban simpanan ' . $record->savingType->name . ' periode ' . $record->period_month . '/' . $record->period_year,
                                    ]);

                                    // Update saving account balance
                                    $savingAccount->update([
                                        'balance' => $savingAccount->balance + $record->obligated_amount,
                                        'total_deposits' => $savingAccount->total_deposits + $record->obligated_amount,
                                    ]);

                                    // Update paid_amount di kewajiban
                                    $record->update([
                                        'paid_amount' => $record->obligated_amount,
                                    ]);
                                }
                            });

                            Notification::make()
                                ->title('Status Diperbarui')
                                ->body($records->count() . ' kewajiban berhasil ditandai sebagai lunas')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Get transaction type from saving type name
     * 
     * @param string $savingTypeName
     * @return string
     */
    private static function getTransactionTypeFromSavingType(string $savingTypeName): string
    {
        $name = strtoupper(trim($savingTypeName));

        if (strpos($name, 'POKOK') !== false) {
            return 'pokok';
        } elseif (strpos($name, 'WAJIB') !== false) {
            return 'wajib';
        } elseif (strpos($name, 'SUKARELA') !== false) {
            return 'sukarela';
        } else {
            // Default to sukarela for safety
            return 'sukarela';
        }
    }
}
