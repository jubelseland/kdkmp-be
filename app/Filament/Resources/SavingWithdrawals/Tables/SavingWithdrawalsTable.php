<?php

namespace App\Filament\Resources\SavingWithdrawals\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use App\Models\Member;
use App\Models\SavingType;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;

class SavingWithdrawalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('bank_reference_number')
                    ->label('Nomor Permintaan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->formatStateUsing(function ($record) {
                        $memberName = $record->member->full_name ?? 'N/A';
                        $memberNumber = $record->member->member_number ?? 'N/A';
                        return "<div class='text-sm'>
                                    <div class='font-medium text-gray-900'>{$memberName}</div>
                                    <div class='text-gray-500'>{$memberNumber}</div>
                                </div>";
                    })
                    ->html()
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
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->placeholder('Tidak ada alasan'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'requested' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'disbursed' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): string => match ($state) {
                        'requested' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'disbursed' => 'heroicon-o-banknotes',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'requested' => 'Permintaan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('request_date')
                    ->label('Tanggal Permintaan')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('approval_date')
                    ->label('Tanggal Persetujuan')
                    ->placeholder('Belum disetujui')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->placeholder('Belum dicairkan')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('disbursement_method')
                    ->label('Metode Pencairan')
                    ->placeholder('Belum dicairkan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('approvedBy.name')
                    ->label('Disetujui Oleh')
                    ->placeholder('Belum disetujui')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('disbursedBy.name')
                    ->label('Dicairkan Oleh')
                    ->placeholder('Belum dicairkan')
                    ->searchable()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'requested' => 'Permintaan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                    ])
                    ->multiple(),

                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->options(Member::all()->pluck('full_name', 'id'))
                    ->searchable()
                    ->preload(),

                SelectFilter::make('saving_type_id')
                    ->label('Jenis Simpanan')
                    ->options(SavingType::all()->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->query(function ($query, array $data) {
                        return $query->when(
                            $data['value'],
                            fn($query, $savingTypeId) => $query->whereHas('savingAccount', function ($query) use ($savingTypeId) {
                                $query->where('saving_type_id', $savingTypeId);
                            })
                        );
                    }),

                Filter::make('request_date_range')
                    ->form([
                        DatePicker::make('request_date_from')
                            ->label('Tanggal Permintaan Dari'),
                        DatePicker::make('request_date_to')
                            ->label('Tanggal Permintaan Sampai'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when(
                                $data['request_date_from'],
                                fn($query, $date) => $query->whereDate('request_date', '>=', $date)
                            )
                            ->when(
                                $data['request_date_to'],
                                fn($query, $date) => $query->whereDate('request_date', '<=', $date)
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                ActionGroup::make([
                    // EditAction::make(),
                    Action::make('approve')
                        ->label('Approve')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->visible(fn($record) => $record && $record->status === 'requested')
                        ->requiresConfirmation()
                        ->modalHeading('Approve Penarikan Simpanan')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui penarikan simpanan ini?')
                        ->action(function ($record, array $data) {
                            $record->update([
                                'status' => 'approved',
                                'approval_date' => now(),
                                'approved_by' => Auth::id(),
                                'approval_notes' => $data['approval_notes'] ?? null,
                            ]);

                            Notification::make()
                                ->title('Penarikan Disetujui')
                                ->body('Penarikan simpanan telah disetujui')
                                ->success()
                                ->send();
                        }),

                    Action::make('reject')
                        ->label('Reject')
                        ->icon('heroicon-m-x-circle')
                        ->color('danger')
                        ->visible(fn($record) => $record && $record->status === 'requested')
                        ->requiresConfirmation()
                        ->modalHeading('Tolak Penarikan Simpanan')
                        ->modalDescription('Apakah Anda yakin ingin menolak penarikan simpanan ini?')
                        ->form([
                            Textarea::make('approval_notes')
                                ->label('Alasan Penolakan')
                                ->placeholder('Masukkan alasan penolakan')
                                ->required()
                                ->rows(3),
                        ])
                        ->action(function ($record, array $data) {
                            $record->update([
                                'status' => 'rejected',
                                'approval_date' => now(),
                                'approved_by' => Auth::id(),
                                'approval_notes' => $data['approval_notes'],
                            ]);

                            Notification::make()
                                ->title('Penarikan Ditolak')
                                ->body('Penarikan simpanan telah ditolak')
                                ->danger()
                                ->send();
                        }),

                    Action::make('disburse')
                        ->label('Cairkan')
                        ->icon('heroicon-m-banknotes')
                        ->color('info')
                        ->visible(fn($record) => $record && $record->status === 'approved')
                        ->requiresConfirmation()
                        ->modalHeading('Cairkan Penarikan Simpanan')
                        ->modalDescription('Apakah Anda yakin ingin mencairkan penarikan simpanan ini?')
                        ->form([
                            Select::make('disbursement_method')
                                ->label('Metode Pencairan')
                                ->options([
                                    'cash' => 'Tunai',
                                    'transfer' => 'Transfer',
                                ])
                                ->required(),
                        ])
                        ->action(function ($record, array $data) {
                            $record->update([
                                'status' => 'disbursed',
                                'disbursement_date' => now(),
                                'disbursed_by' => Auth::id(),
                                'disbursement_method' => $data['disbursement_method'],
                                'disbursement_notes' => $data['disbursement_notes'] ?? null,
                            ]);

                            // Update saving account balance
                            $savingAccount = $record->savingAccount;
                            $balanceBefore = $savingAccount->balance;
                            $balanceAfter = $balanceBefore - $record->amount;

                            $savingAccount->update([
                                'balance' => $balanceAfter,
                                'total_withdrawals' => $savingAccount->total_withdrawals + $record->amount,
                            ]);

                            // Auto-create SavingTransaction
                            $referenceNumber = 'TRX' . date('dmY') . strtoupper(substr(md5(uniqid()), 0, 4));

                            // Get disbursement method
                            $disbursementMethod = $data['disbursement_method'] ?? 'cash';

                            // Find any active payment method (just for reference, not used for account mapping)
                            $paymentMethod = \App\Models\PaymentMethod::where('cooperative_id', $record->cooperative_id)
                                ->where('is_active', true)
                                ->orderBy('created_at')
                                ->first();

                            if ($paymentMethod) {
                                \App\Models\SavingTransaction::create([
                                    'reference_number' => $referenceNumber,
                                    'transaction_type' => 'penarikan',
                                    'transaction_date' => now(),
                                    'amount' => $record->amount,
                                    'saving_account_id' => $savingAccount->id,
                                    'payment_method_id' => $paymentMethod->id,
                                    'cooperative_id' => $record->cooperative_id,
                                    'confirmation_status' => 'confirmed',
                                    'balance_before' => $balanceBefore,
                                    'balance_after' => $balanceAfter,
                                    'processed_by' => Auth::id(),
                                    'description' => 'Pencairan penarikan simpanan - ' . $record->bank_reference_number . ' [DISBURSEMENT_METHOD:' . $disbursementMethod . ']',
                                ]);
                            }

                            Notification::make()
                                ->title('Penarikan Dicairkan')
                                ->body('Penarikan simpanan telah dicairkan, saldo rekening diperbarui, dan transaksi telah dicatat')
                                ->success()
                                ->send();
                        }),
                ]),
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
