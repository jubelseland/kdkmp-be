<?php

namespace App\Filament\Resources\SavingTransactions\Tables;

use App\Filament\Exports\SavingTransactionExporter;
use App\Filament\Imports\SavingTransactionImporter;
use App\Models\SavingTransaction;
use App\Models\SavingAccount;
use Illuminate\Support\Facades\DB;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ImportAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SavingTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Nomor Referensi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('savingAccount.member.full_name')
                    ->label('Nama Anggota')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('savingAccount.account_number')
                    ->label('Rekening Simpanan')
                    ->formatStateUsing(function ($record) {
                        $savingType = $record->savingAccount->savingType->name ?? 'N/A';
                        $accountNumber = $record->savingAccount->account_number ?? 'N/A';
                        return "<div class='text-sm'>
                                    <div class='font-medium text-gray-900'>{$savingType}</div>
                                    <div class='text-gray-500'>{$accountNumber}</div>
                                </div>";
                    })
                    ->html()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'pokok' => 'primary',
                        'wajib' => 'info',
                        'sukarela' => 'success',
                        'penarikan' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'pokok' => 'Simpanan Pokok',
                        'wajib' => 'Simpanan Wajib',
                        'sukarela' => 'Simpanan Sukarela',
                        'penarikan' => 'Penarikan',
                        default => $state,
                    })
                    ->icon(fn(string $state): ?string => match ($state) {
                        'pokok' => 'heroicon-o-banknotes',
                        'wajib' => 'heroicon-o-check-circle',
                        'sukarela' => 'heroicon-o-plus-circle',
                        'penarikan' => 'heroicon-o-minus-circle',
                        default => null,
                    })
                    ->searchable()
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('balance_before')
                    ->label('Saldo Sebelum')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('balance_after')
                    ->label('Saldo Sesudah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('confirmation_status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn(string $state): ?string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'confirmed' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        default => null,
                    })
                    ->color(fn(string $state): string => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'pending' => 'Pending',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->date()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('processedBy.name')
                    ->label('Diproses Oleh')
                    ->placeholder('Belum diproses')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('rejection_reason')
                    ->label('Alasan Penolakan')
                    ->placeholder('-')
                    ->limit(50)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();
                        if (strlen($state) <= 50) {
                            return null;
                        }
                        return $state;
                    })
                    ->visible(fn($record) => $record && $record->confirmation_status === 'rejected'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                // Filter berdasarkan jenis transaksi
                SelectFilter::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->options([
                        'pokok' => 'Simpanan Pokok',
                        'wajib' => 'Simpanan Wajib',
                        'sukarela' => 'Simpanan Sukarela',
                        'penarikan' => 'Penarikan',
                    ])
                    ->multiple(),

                // Filter berdasarkan metode pembayaran
                SelectFilter::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->relationship('paymentMethod', 'name')
                    ->searchable()
                    ->preload(),

                // Filter berdasarkan tanggal transaksi
                Filter::make('transaction_date')
                    ->form([
                        DatePicker::make('transaction_from')
                            ->label('Dari Tanggal'),
                        DatePicker::make('transaction_until')
                            ->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['transaction_from'],
                                fn(Builder $query, $date): Builder => $query->whereDate('transaction_date', '>=', $date),
                            )
                            ->when(
                                $data['transaction_until'],
                                fn(Builder $query, $date): Builder => $query->whereDate('transaction_date', '<=', $date),
                            );
                    }),

                // Filter untuk transaksi hari ini
                Filter::make('today')
                    ->label('Hari Ini')
                    ->query(fn(Builder $query): Builder => $query->whereDate('transaction_date', today())),

                // Filter untuk transaksi minggu ini
                Filter::make('this_week')
                    ->label('Minggu Ini')
                    ->query(fn(Builder $query): Builder => $query->whereBetween('transaction_date', [
                        now()->startOfWeek(),
                        now()->endOfWeek(),
                    ])),

                // Filter untuk transaksi bulan ini
                Filter::make('this_month')
                    ->label('Bulan Ini')
                    ->query(fn(Builder $query): Builder => $query->whereMonth('transaction_date', now()->month)
                        ->whereYear('transaction_date', now()->year)),

                TrashedFilter::make(),
            ])

            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('view_transfer_proof')
                        ->label('Lihat Bukti Transfer')
                        ->icon('heroicon-o-photo')
                        ->visible(fn($record) => filled($record->transfer_proof))
                        ->url(fn($record) => asset('storage/' . $record->transfer_proof))
                        ->openUrlInNewTab(),
                    Action::make('approve')
                        ->label('Setujui')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn($record) => $record && $record->confirmation_status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Transaksi')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui transaksi ini?')
                        ->action(function ($record) {
                            DB::transaction(function () use ($record) {
                                // Lock saving account untuk mencegah race condition
                                $savingAccount = SavingAccount::lockForUpdate()
                                    ->find($record->saving_account_id);

                                // Hitung balance_before berdasarkan transaksi terakhir yang sudah dikonfirmasi
                                // Gunakan updated_at untuk mendapatkan transaksi yang benar-benar terakhir dikonfirmasi
                                $lastConfirmedTransaction = SavingTransaction::where('saving_account_id', $savingAccount->id)
                                    ->where('confirmation_status', 'confirmed')
                                    ->orderBy('updated_at', 'desc')
                                    ->first();

                                $balanceBefore = $lastConfirmedTransaction
                                    ? $lastConfirmedTransaction->balance_after
                                    : $savingAccount->balance;

                                $amount = $record->amount;

                                // Hitung balance_after berdasarkan jenis transaksi
                                $balanceAfter = $balanceBefore;
                                if ($record->transaction_type === 'pokok' || $record->transaction_type === 'wajib' || $record->transaction_type === 'sukarela') {
                                    $balanceAfter = $balanceBefore + $amount;
                                } elseif ($record->transaction_type === 'penarikan') {
                                    // Validasi saldo cukup untuk penarikan
                                    if ($balanceBefore < $amount) {
                                        Notification::make()
                                            ->title('Gagal Approve')
                                            ->body('Saldo tidak mencukupi untuk penarikan')
                                            ->danger()
                                            ->send();
                                        return;
                                    }
                                    $balanceAfter = $balanceBefore - $amount;
                                }

                                // Update transaksi dengan balance yang benar
                                $record->update([
                                    'balance_before' => $balanceBefore, // Update balance_before yang benar
                                    'confirmation_status' => 'confirmed',
                                    'balance_after' => $balanceAfter,
                                    'processed_by' => Auth::id(),
                                ]);

                                // Update saldo rekening
                                $savingAccount->update([
                                    'balance' => $balanceAfter,
                                    'total_deposits' => $savingAccount->total_deposits + (in_array($record->transaction_type, ['pokok', 'wajib', 'sukarela']) ? $amount : 0),
                                    'total_withdrawals' => $savingAccount->total_withdrawals + ($record->transaction_type === 'penarikan' ? $amount : 0),
                                ]);

                                // Update saving obligation jika transaksi terkait dengan obligation
                                if ($record->saving_obligation_id) {
                                    $obligation = \App\Models\SavingObligation::find($record->saving_obligation_id);
                                    if ($obligation) {
                                        $obligation->updatePaidAmount();

                                        // Update status dan paid_off_date jika sudah lunas
                                        if ($obligation->remaining_amount <= 0) {
                                            $obligation->update([
                                                'status' => 'paid',
                                                'paid_off_date' => now(),
                                            ]);
                                        }
                                    }
                                }
                            });

                            Notification::make()
                                ->title('Transaksi Disetujui')
                                ->body('Saldo rekening telah diperbarui')
                                ->success()
                                ->send();
                        }),

                    Action::make('reject')
                        ->slideOver()
                        ->label('Tolak')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn($record) => $record && $record->confirmation_status === 'pending')
                        ->form([
                            Textarea::make('rejection_reason')
                                ->label('Alasan Penolakan')
                                ->placeholder('Masukkan alasan penolakan transaksi...')
                                ->required()
                                ->rows(3),
                        ])
                        ->modalHeading('Tolak Transaksi')
                        ->modalIcon('heroicon-o-x-circle')
                        ->action(function ($record, array $data) {
                            // Safety: hanya boleh menolak transaksi yang masih pending
                            if ($record->confirmation_status !== 'pending') {
                                Notification::make()
                                    ->title('Aksi tidak diizinkan')
                                    ->body('Hanya transaksi dengan status Pending yang dapat ditolak.')
                                    ->warning()
                                    ->send();
                                return;
                            }

                            $record->update([
                                'confirmation_status' => 'rejected',
                                'processed_by' => Auth::id(),
                                'rejection_reason' => $data['rejection_reason'],
                            ]);

                            Notification::make()
                                ->title('Transaksi Ditolak')
                                ->body('Alasan: ' . $data['rejection_reason'])
                                ->danger()
                                ->send();
                        }),
                ])

            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export Transaksi')
                    ->exporter(SavingTransactionExporter::class)
                    ->icon('heroicon-m-arrow-up-tray'),
                ImportAction::make()
                    ->label('Import Transaksi')
                    ->importer(SavingTransactionImporter::class)
                    ->icon('heroicon-m-arrow-down-tray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Export Transaksi selected')
                        ->exporter(SavingTransactionExporter::class)
                        ->icon('heroicon-m-arrow-up-tray'),
                    BulkAction::make('bulk_approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Transaksi Terpilih')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui semua transaksi yang dipilih?')
                        ->action(function ($records) {
                            $approvedCount = 0;

                            /** @var \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection $records */
                            foreach ($records as $record) {
                                if ($record->confirmation_status !== 'pending') {
                                    continue;
                                }

                                DB::transaction(function () use ($record, &$approvedCount) {
                                    // Lock saving account untuk mencegah race condition
                                    $savingAccount = SavingAccount::lockForUpdate()
                                        ->find($record->saving_account_id);

                                    if (! $savingAccount) {
                                        return;
                                    }

                                    // Hitung balance_before berdasarkan transaksi terakhir yang sudah dikonfirmasi
                                    $lastConfirmedTransaction = SavingTransaction::where('saving_account_id', $savingAccount->id)
                                        ->where('confirmation_status', 'confirmed')
                                        ->orderBy('updated_at', 'desc')
                                        ->first();

                                    $balanceBefore = $lastConfirmedTransaction
                                        ? $lastConfirmedTransaction->balance_after
                                        : $savingAccount->balance;

                                    $amount = $record->amount;

                                    // Hitung balance_after berdasarkan jenis transaksi
                                    $balanceAfter = $balanceBefore;
                                    if (in_array($record->transaction_type, ['pokok', 'wajib', 'sukarela'], true)) {
                                        $balanceAfter = $balanceBefore + $amount;
                                    } elseif ($record->transaction_type === 'penarikan') {
                                        if ($balanceBefore < $amount) {
                                            Notification::make()
                                                ->title('Gagal Approve')
                                                ->body("Saldo tidak mencukupi untuk penarikan pada transaksi {$record->reference_number}")
                                                ->danger()
                                                ->send();
                                            return;
                                        }
                                        $balanceAfter = $balanceBefore - $amount;
                                    }

                                    // Update transaksi dengan balance yang benar
                                    $record->update([
                                        'balance_before' => $balanceBefore,
                                        'confirmation_status' => 'confirmed',
                                        'balance_after' => $balanceAfter,
                                        'processed_by' => Auth::id(),
                                    ]);

                                    // Update saldo rekening
                                    $savingAccount->update([
                                        'balance' => $balanceAfter,
                                        'total_deposits' => $savingAccount->total_deposits + (in_array($record->transaction_type, ['pokok', 'wajib', 'sukarela'], true) ? $amount : 0),
                                        'total_withdrawals' => $savingAccount->total_withdrawals + ($record->transaction_type === 'penarikan' ? $amount : 0),
                                    ]);

                                    // Update saving obligation jika transaksi terkait dengan obligation
                                    if ($record->saving_obligation_id) {
                                        $obligation = \App\Models\SavingObligation::find($record->saving_obligation_id);
                                        if ($obligation) {
                                            $obligation->updatePaidAmount();

                                            if ($obligation->remaining_amount <= 0) {
                                                $obligation->update([
                                                    'status' => 'paid',
                                                    'paid_off_date' => now(),
                                                ]);
                                            }
                                        }
                                    }

                                    $approvedCount++;
                                });
                            }

                            if ($approvedCount > 0) {
                                Notification::make()
                                    ->title("{$approvedCount} transaksi berhasil disetujui")
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Tidak ada transaksi pending yang diproses')
                                    ->warning()
                                    ->send();
                            }
                        }),
                    BulkAction::make('bulk_reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->form([
                            Textarea::make('rejection_reason')
                                ->label('Alasan Penolakan')
                                ->placeholder('Masukkan alasan penolakan untuk semua transaksi terpilih...')
                                ->required()
                                ->rows(3),
                        ])
                        ->modalHeading('Tolak Transaksi Terpilih')
                        ->modalIcon('heroicon-o-x-circle')
                        ->action(function ($records, array $data) {
                            $rejectedCount = 0;

                            /** @var \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection $records */
                            foreach ($records as $record) {
                                // Hanya proses transaksi pending
                                if ($record->confirmation_status !== 'pending') {
                                    continue;
                                }

                                $record->update([
                                    'confirmation_status' => 'rejected',
                                    'processed_by' => Auth::id(),
                                    'rejection_reason' => $data['rejection_reason'],
                                ]);

                                $rejectedCount++;
                            }

                            if ($rejectedCount > 0) {
                                Notification::make()
                                    ->title("{$rejectedCount} transaksi berhasil ditolak")
                                    ->danger()
                                    ->body('Alasan: ' . $data['rejection_reason'])
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Tidak ada transaksi pending yang diproses')
                                    ->warning()
                                    ->send();
                            }
                        }),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
