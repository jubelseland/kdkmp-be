<?php

namespace App\Filament\Resources\CourierWithdrawals\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Filament\Tables\Enums\FiltersLayout;

class CourierWithdrawalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('withdrawal_number')
                    ->label('Kode Penarikan')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Nomor penarikan disalin'),
                TextColumn::make('courier.name')
                    ->label('Nama Kurir')
                    ->formatStateUsing(function ($record) {
                        $courierName = $record->courier->name ?? 'N/A';
                        $courierCode = $record->courier->code ?? 'N/A';
                        return "<div class='text-sm'>
                                    <div class='font-medium text-gray-900'>{$courierName}</div>
                                    <div class='text-gray-500'>{$courierCode}</div>
                                </div>";
                    })
                    ->html()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total'),
                    ]),
                TextColumn::make('courierBank.bank_name')
                    ->label('Bank')
                    ->formatStateUsing(function ($record) {
                        if (!$record->courierBank) {
                            return '<div class="text-sm text-gray-500">N/A</div>';
                        }
                        $bankName = $record->courierBank->bank_name;
                        $accountNumber = $record->courierBank->account_number;
                        $accountHolder = $record->courierBank->account_holder_name;
                        return "<div class='text-sm'>
                                    <div class='font-medium text-gray-900'>{$bankName}</div>
                                    <div class='text-gray-500'>{$accountNumber}</div>
                                    <div class='text-gray-500'>{$accountHolder}</div>
                                </div>";
                    })
                    ->html()
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'requested' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'disbursed' => 'info',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): string => match ($state) {
                        'requested' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'disbursed' => 'heroicon-o-banknotes',
                        'cancelled' => 'heroicon-o-no-symbol',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'requested' => 'Permintaan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('request_date')
                    ->label('Tgl Permintaan')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('approval_date')
                    ->label('Tgl Persetujuan')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approvedBy.name')
                    ->label('Disetujui Oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursement_date')
                    ->label('Tgl Pencairan')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursedBy.name')
                    ->label('Dicairkan Oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_method')
                    ->label('Metode Pencairan')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'cash' => 'success',
                        'transfer' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'cash' => 'Tunai',
                        'transfer' => 'Transfer',
                        default => $state ?? '-',
                    })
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
                    ->options([
                        'requested' => 'Permintaan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                        'cancelled' => 'Dibatalkan',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::approveAction(),
                    self::rejectAction(),
                    self::disburseAction(),
                ])
                    ->label('Aksi')
                    ->icon('heroicon-o-ellipsis-vertical')
                    ->size('sm')
                    ->color('primary')
                    ->button(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    protected static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui Penarikan')
            ->modalDescription('Apakah Anda yakin ingin menyetujui permintaan penarikan ini?')
            ->form([
                DatePicker::make('approval_date')
                    ->label('Tanggal Persetujuan')
                    ->default(now())
                    ->required(),
            ])
            ->action(function ($record, array $data) {
                if ($record->status !== 'requested') {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Hanya permintaan dengan status "Permintaan" yang dapat disetujui')
                        ->danger()
                        ->send();
                    return;
                }

                $record->update([
                    'status' => 'approved',
                    'approval_date' => $data['approval_date'],
                    'approved_by' => Auth::id(),
                ]);

                Notification::make()
                    ->title('Berhasil')
                    ->body('Permintaan penarikan telah disetujui')
                    ->success()
                    ->send();
            })
            ->visible(fn($record) => $record->status === 'requested');
    }

    protected static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Tolak Penarikan')
            ->modalDescription('Apakah Anda yakin ingin menolak permintaan penarikan ini?')
            ->form([
                DatePicker::make('approval_date')
                    ->label('Tanggal Penolakan')
                    ->default(now())
                    ->required(),
                Textarea::make('approval_notes')
                    ->label('Alasan Penolakan')
                    ->rows(3)
                    ->required()
                    ->placeholder('Masukkan alasan penolakan'),
            ])
            ->action(function ($record, array $data) {
                if ($record->status !== 'requested') {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Hanya permintaan dengan status "Permintaan" yang dapat ditolak')
                        ->danger()
                        ->send();
                    return;
                }

                $record->update([
                    'status' => 'rejected',
                    'approval_date' => $data['approval_date'],
                    'approved_by' => Auth::id(),
                    'approval_notes' => $data['approval_notes'],
                ]);

                Notification::make()
                    ->title('Berhasil')
                    ->body('Permintaan penarikan telah ditolak')
                    ->success()
                    ->send();
            })
            ->visible(fn($record) => $record->status === 'requested');
    }

    protected static function disburseAction(): Action
    {
        return Action::make('disburse')
            ->label('Cairkan')
            ->icon('heroicon-o-banknotes')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading('Cairkan Dana')
            ->modalDescription('Apakah Anda yakin dana sudah ditransfer ke rekening kurir?')
            ->form([
                DatePicker::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->default(now())
                    ->required(),
                Select::make('payment_method')
                    ->label('Metode Pencairan')
                    ->options([
                        'cash' => 'Tunai',
                        'transfer' => 'Transfer',
                    ])
                    ->required()
                    ->native(false)
                    ->helperText('Pilih metode pembayaran untuk pencairan dana ke kurir'),
            ])
            ->action(function ($record, array $data) {
                if ($record->status !== 'approved') {
                    Notification::make()
                        ->title('Gagal')
                        ->body('Hanya permintaan yang sudah disetujui yang dapat dicairkan')
                        ->danger()
                        ->send();
                    return;
                }

                // Deduct from courier wallet with transaction logging
                $courier = $record->courier;
                $wallet = $courier->getOrCreateWallet();

                try {
                    $transaction = $wallet->debit(
                        (float) $record->amount,
                        'withdrawal',
                        $record->id,
                        "Penarikan dana #{$record->withdrawal_number}"
                    );

                    if (!$transaction) {
                        throw new \Exception("Failed to create debit transaction");
                    }
                } catch (\Exception $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage() === 'Insufficient balance' ? 'Saldo wallet kurir tidak mencukupi' : 'Gagal melakukan penarikan: ' . $e->getMessage())
                        ->danger()
                        ->send();
                    return;
                }

                $record->update([
                    'status' => 'disbursed',
                    'disbursement_date' => $data['disbursement_date'],
                    'disbursed_by' => Auth::id(),
                    'payment_method' => $data['payment_method'],
                ]);

                // Create auto journal entry for withdrawal disbursement
                // Debit: Hutang Kurir, Credit: Bank
                try {
                    $journal = \App\Services\AutoJournalService::createFromCourierWithdrawal($record);
                    if ($journal) {
                        \Illuminate\Support\Facades\Log::info("CourierWithdrawalsTable: Auto journal created successfully for withdrawal #{$record->id}: {$journal->journal_number}");
                    } else {
                        \Illuminate\Support\Facades\Log::error("CourierWithdrawalsTable: Failed to create auto journal for withdrawal #{$record->id}");
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("CourierWithdrawalsTable: Error creating journal for withdrawal #{$record->id}: " . $e->getMessage());
                }

                Notification::make()
                    ->title('Berhasil')
                    ->body('Dana telah dicairkan dan saldo wallet kurir telah dikurangi')
                    ->success()
                    ->send();
            })
            ->visible(fn($record) => $record->status === 'approved');
    }
}
