<?php

namespace App\Filament\Resources\SavingTransactions\Tables;

use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Services\SavingTransactionSettlementService;
use App\Support\InternalMarkers;
use App\Support\MediaUrl;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SavingTransactionsTable
{
    /**
     * Hanya transaksi terkonfirmasi terakhir pada rekening (selain jasa) yang bisa dibatalkan,
     * sama dengan aturan di servis, supaya tombolnya tidak muncul untuk transaksi yang pasti ditolak.
     */
    private static function canBeCancelled(SavingTransaction $record): bool
    {
        if ($record->confirmation_status !== 'confirmed' || $record->transaction_type === 'jasa' || InternalMarkers::isPaymentCounterpart($record->description)) {
            return false;
        }

        return app(SavingTransactionSettlementService::class)->lastConfirmedTransactionId((int) $record->saving_account_id) === (int) $record->getKey();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Nomor Referensi')
                    ->searchable()
                    ->sortable(),
                // Nama anggota, nomor rekening, dan jenis simpanan digabung dalam satu kolom.
                TextColumn::make('savingAccount.member.full_name')
                    ->label('Anggota')
                    ->description(fn ($record): string => collect([
                        $record->savingAccount?->account_number,
                        $record->savingAccount?->savingType?->name,
                    ])->filter()->implode(' · '))
                    // Cari nama anggota atau nomor rekening. Array kolom relasi tidak didukung Filament,
                    // jadi pencarian ditulis manual. Rekening yang cocok dicari lebih dulu (ratusan
                    // baris), lalu transaksinya diambil lewat saving_account_id; bentuk whereHas
                    // bersarang memeriksa setiap transaksi satu per satu dan lambat untuk data besar.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn(
                        'saving_account_id',
                        SavingAccount::query()
                            ->select('id')
                            ->where('account_number', 'like', "%{$search}%")
                            ->orWhereIn('member_id', Member::query()->select('id')->where('full_name', 'like', "%{$search}%")),
                    ))
                    ->sortable(),
                TextColumn::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pokok' => 'primary',
                        'wajib' => 'info',
                        'sukarela' => 'success',
                        'jasa' => 'warning',
                        'penarikan' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pokok' => 'Simpanan Pokok',
                        'wajib' => 'Simpanan Wajib',
                        'sukarela' => 'Simpanan Sukarela',
                        'penarikan' => 'Penarikan',
                        'jasa' => 'Jasa Simpanan',
                        default => $state,
                    })
                    ->icon(fn (string $state): ?string => match ($state) {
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
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('balance_before')
                    ->label('Saldo Sebelum')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('balance_after')
                    ->label('Saldo Sesudah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->sortable(),
                TextColumn::make('confirmation_status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (string $state): ?string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'confirmed' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'cancelled' => 'heroicon-o-arrow-uturn-left',
                        default => null,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'confirmed' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Menunggu',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    // Alasan penolakan tampil di bawah status, bukan kolom sendiri yang kosong untuk
                    // hampir semua baris.
                    ->description(fn ($record): ?string => $record->confirmation_status === 'rejected' && filled($record->rejection_reason)
                        ? str($record->rejection_reason)->limit(40)->toString()
                        : null)
                    ->tooltip(fn ($record): ?string => $record->confirmation_status === 'rejected' ? $record->rejection_reason : null)
                    ->sortable(),
                TextColumn::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('processedBy.name')
                    ->label('Diproses Oleh')
                    ->placeholder('Belum diproses')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                        'jasa' => 'Jasa Simpanan',
                    ])
                    ->multiple(),

                // Filter berdasarkan metode pembayaran
                SelectFilter::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->relationship('paymentMethod', 'name')
                    ->searchable()
                    ->preload(),

                // Satu filter tanggal: pilihan cepat (hari ini, minggu ini, bulan ini) atau rentang sendiri.
                Filter::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->form([
                        Select::make('period')
                            ->label('Periode')
                            ->options([
                                'today' => 'Hari ini',
                                'this_week' => 'Minggu ini',
                                'this_month' => 'Bulan ini',
                                'custom' => 'Pilih tanggal sendiri',
                            ])
                            ->placeholder('Semua tanggal')
                            ->native(false)
                            ->live(),
                        DatePicker::make('transaction_from')
                            ->label('Dari Tanggal')
                            ->visible(fn (Get $get): bool => $get('period') === 'custom'),
                        DatePicker::make('transaction_until')
                            ->label('Sampai Tanggal')
                            ->visible(fn (Get $get): bool => $get('period') === 'custom'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['period'] ?? null) {
                            'today' => $query->whereOnDate('transaction_date', today()),
                            'this_week' => $query->whereBetween('transaction_date', [now()->startOfWeek(), now()->endOfWeek()]),
                            'this_month' => $query->whereInMonthOf('transaction_date', now()),
                            'custom' => $query
                                ->when($data['transaction_from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDateFrom('transaction_date', $date))
                                ->when($data['transaction_until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDateUntil('transaction_date', $date)),
                            default => $query,
                        };
                    })
                    ->indicateUsing(function (array $data): array {
                        $label = match ($data['period'] ?? null) {
                            'today' => 'Hari ini',
                            'this_week' => 'Minggu ini',
                            'this_month' => 'Bulan ini',
                            'custom' => collect([
                                filled($data['transaction_from'] ?? null) ? 'dari '.Carbon::parse($data['transaction_from'])->format('d M Y') : null,
                                filled($data['transaction_until'] ?? null) ? 'sampai '.Carbon::parse($data['transaction_until'])->format('d M Y') : null,
                            ])->filter()->implode(' '),
                            default => null,
                        };

                        return filled($label) ? ['Tanggal: '.$label] : [];
                    }),
                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::Large)

            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('view_transfer_proof')
                        ->label('Lihat Bukti Transfer')
                        ->icon('heroicon-o-photo')
                        ->visible(fn ($record) => filled($record->transfer_proof))
                        ->url(fn ($record) => MediaUrl::fromKey($record->transfer_proof))
                        ->openUrlInNewTab(),
                    Action::make('approve')
                        ->authorize('update')
                        ->label('Setujui')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn ($record) => $record && $record->confirmation_status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Transaksi')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui transaksi ini?')
                        ->action(function ($record) {
                            try {
                                app(SavingTransactionSettlementService::class)->settle($record, Auth::id());

                                Notification::make()
                                    ->title('Transaksi Disetujui')
                                    ->body('Saldo rekening telah diperbarui')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Gagal Menyetujui')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('reject')
                        ->authorize('update')
                        ->slideOver()
                        ->label('Tolak')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn ($record) => $record && $record->confirmation_status === 'pending')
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
                            try {
                                app(SavingTransactionSettlementService::class)->rejectPending(
                                    $record,
                                    $data['rejection_reason'],
                                    Auth::id(),
                                );

                                Notification::make()
                                    ->title('Transaksi Ditolak')
                                    ->body('Alasan: '.$data['rejection_reason'])
                                    ->danger()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Aksi tidak diizinkan')
                                    ->body($e->getMessage())
                                    ->warning()
                                    ->send();
                            }
                        }),

                    Action::make('cancel')
                        ->authorize('update')
                        ->slideOver()
                        ->label('Batalkan')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('gray')
                        ->visible(fn ($record) => $record && self::canBeCancelled($record))
                        ->form([
                            Textarea::make('reason')
                                ->label('Alasan Pembatalan')
                                ->placeholder('Masukkan alasan pembatalan transaksi...')
                                ->required()
                                ->rows(3),
                        ])
                        ->modalHeading('Batalkan Transaksi')
                        ->modalIcon('heroicon-o-arrow-uturn-left')
                        ->requiresConfirmation()
                        ->action(function ($record, array $data) {
                            try {
                                app(SavingTransactionSettlementService::class)->cancelLastConfirmed(
                                    $record,
                                    $data['reason'],
                                    Auth::id(),
                                );

                                Notification::make()
                                    ->title('Transaksi Dibatalkan')
                                    ->body('Saldo rekening telah dikembalikan.')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Gagal Membatalkan')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                ]),

            ])
            ->headerActions([
                //
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_approve')
                        ->authorize(fn (): bool => Auth::user()?->can('Update:SavingTransaction') ?? false)
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Transaksi Terpilih')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui semua transaksi yang dipilih?')
                        ->action(function ($records): void {
                            self::runBulk($records, 'disetujui', 'Gagal Menyetujui', fn (SavingTransaction $record) => app(SavingTransactionSettlementService::class)->settle($record, Auth::id()));
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulk_reject')
                        ->authorize(fn (): bool => Auth::user()?->can('Update:SavingTransaction') ?? false)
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
                        ->action(function ($records, array $data): void {
                            self::runBulk($records, 'ditolak', 'Gagal Menolak', fn (SavingTransaction $record) => app(SavingTransactionSettlementService::class)->rejectPending($record, $data['rejection_reason'], Auth::id()));
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),            ]);
    }

    /**
     * Proses transaksi pending satu per satu dan kirim satu notifikasi ringkasan,
     * bukan satu notifikasi per kegagalan.
     *
     * @param  iterable<SavingTransaction>  $records
     * @param  callable(SavingTransaction): mixed  $process
     */
    private static function runBulk(iterable $records, string $doneLabel, string $failureTitle, callable $process): void
    {
        $done = 0;
        $failures = [];

        foreach ($records as $record) {
            if ($record->confirmation_status !== 'pending') {
                continue;
            }

            try {
                $process($record);
                $done++;
            } catch (\Throwable $e) {
                $failures[] = "{$record->reference_number}: {$e->getMessage()}";
            }
        }

        if ($done > 0) {
            Notification::make()->title("{$done} transaksi berhasil {$doneLabel}")->success()->send();
        }

        if ($failures !== []) {
            $shown = array_slice($failures, 0, 5);
            $rest = count($failures) - count($shown);

            Notification::make()
                ->title($failureTitle.': '.count($failures).' transaksi')
                ->body(implode("\n", $shown).($rest > 0 ? "\n... dan {$rest} lainnya." : ''))
                ->danger()
                ->persistent()
                ->send();
        }

        if ($done === 0 && $failures === []) {
            Notification::make()->title('Tidak ada transaksi pending yang diproses')->warning()->send();
        }
    }
}
