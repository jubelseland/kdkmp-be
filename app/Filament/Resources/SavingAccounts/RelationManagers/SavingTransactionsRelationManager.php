<?php

namespace App\Filament\Resources\SavingAccounts\RelationManagers;

use App\Filament\Exports\SavingTransactionExporter;
use App\Support\UploadHelper;
use App\Filament\Imports\SavingTransactionImporter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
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
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;

class SavingTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'savingTransactions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        $savingType = $ownerRecord->savingType->name ?? 'Simpanan';
        return "Transaksi {$savingType}";
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('transaction_info')
                        ->label('Informasi Transaksi')
                        ->icon('heroicon-o-document-text')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih jenis transaksi')
                        ->schema([
                            TextInput::make('reference_number')
                                ->label('Nomor Referensi')
                                ->disabled()
                                ->dehydrated()
                                ->default(function () {
                                    return \App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm::generateReferenceNumber();
                                }),
                            ToggleButtons::make('transaction_type')
                                ->label('Jenis Transaksi')
                                ->options([
                                    'pokok' => 'Simpanan Pokok',
                                    'wajib' => 'Simpanan Wajib',
                                    'sukarela' => 'Simpanan Sukarela',
                                    'penarikan' => 'Penarikan',
                                ])
                                ->colors([
                                    'pokok' => 'primary',
                                    'wajib' => 'info',
                                    'sukarela' => 'success',
                                    'penarikan' => 'danger',
                                ])
                                ->icons([
                                    'pokok' => 'heroicon-o-banknotes',
                                    'wajib' => 'heroicon-o-check-circle',
                                    'sukarela' => 'heroicon-o-plus-circle',
                                    'penarikan' => 'heroicon-o-minus-circle',
                                ])
                                ->inline()
                                ->required()
                                ->live(),
                            DatePicker::make('transaction_date')
                                ->label('Tanggal Transaksi')
                                ->default(now())
                                ->required(),
                        ]),

                    Step::make('amount')
                        ->label('Jumlah Transaksi')
                        ->icon('heroicon-o-banknotes')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Masukkan jumlah transaksi')
                        ->schema([
                            TextInput::make('amount')
                                ->label('Jumlah Transaksi')
                                ->numeric()
                                ->prefix('Rp')
                                ->required()
                                ->placeholder('10,000')
                                ->inputMode('decimal')
                                ->minValue(1000),
                        ]),

                    Step::make('payment_method')
                        ->label('Metode Pembayaran')
                        ->icon('heroicon-o-credit-card')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih metode pembayaran')
                        ->schema([
                            Select::make('payment_method_id')
                                ->label('Metode Pembayaran')
                                ->relationship('paymentMethod', 'name')
                                ->searchable()
                                ->preload()
                                ->required(),
                            FileUpload::make('transfer_proof')
                                ->label('Bukti Transfer')
                                ->image()
                                ->directory('transfer-proofs')
                                ->disk('s3-proxy')
                                ->visibility('public')
                                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                ->maxSize(2048),
                            Textarea::make('description')
                                ->label('Keterangan')
                                ->placeholder('Catatan transaksi (opsional)')
                                ->rows(3)
                                ->columnSpanFull(),
                        ]),
                ]),
            ])->columns(1);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // balance_before dari saldo rekening (parent record)
        /** @var \App\Models\SavingAccount $account */
        $account = $this->getOwnerRecord();
        $data['balance_before'] = (float) ($account->balance ?? 0);
        $data['balance_after'] = $data['balance_before'];
        $data['confirmation_status'] = 'pending';
        $data['processed_by'] = null;
        $data['cooperative_id'] = \Illuminate\Support\Facades\Auth::id() ? (\App\Models\User::find(\Illuminate\Support\Facades\Auth::id())->cooperative_id ?? null) : null;

        // reference_number jika belum ada
        if (empty($data['reference_number'])) {
            $data['reference_number'] = \App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm::generateReferenceNumber();
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->mutateFormDataBeforeCreate($data);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('reference_number')
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Nomor Referensi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('transaction_type')
                    ->label('Jenis Transaksi')
                    ->badge()
                    ->searchable()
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
            ])
            ->filters([
                SelectFilter::make('confirmation_status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Pending',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                    ]),
                Filter::make('transaction_date')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn(Builder $q, $date) => $q->whereDate('transaction_date', '>=', $date))
                            ->when($data['until'] ?? null, fn(Builder $q, $date) => $q->whereDate('transaction_date', '<=', $date));
                    }),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('approve')
                        ->label('Approve')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->visible(fn($record) => $record && $record->confirmation_status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Approve Transaksi')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui transaksi ini?')
                        ->action(function ($record) {
                            $savingAccount = $record->savingAccount;
                            $balanceBefore = $record->balance_before;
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

                            // Update transaksi
                            $record->update([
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

                            Notification::make()
                                ->title('Transaksi Disetujui')
                                ->body('Saldo rekening telah diperbarui')
                                ->success()
                                ->send();
                        }),

                    Action::make('reject')
                        ->slideOver()
                        ->label('Reject')
                        ->icon('heroicon-m-x-circle')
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
                            // Jika transaksi sebelumnya sudah confirmed, perlu rollback saldo
                            if ($record->confirmation_status === 'confirmed' && $record->balance_after !== null) {
                                $savingAccount = $record->savingAccount;
                                $balanceAfter = $record->balance_after;
                                $amount = $record->amount;

                                // Rollback saldo ke balance_before
                                $balanceBefore = $record->balance_before;

                                // Update saldo rekening ke balance_before
                                $savingAccount->update([
                                    'balance' => $balanceBefore,
                                    'total_deposits' => $savingAccount->total_deposits - (in_array($record->transaction_type, ['pokok', 'wajib', 'sukarela']) ? $amount : 0),
                                    'total_withdrawals' => $savingAccount->total_withdrawals - ($record->transaction_type === 'penarikan' ? $amount : 0),
                                ]);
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
                CreateAction::make()
                    ->label('Transaksi Baru')
                    ->icon('heroicon-m-plus-circle')
                    ->modalHeading('Transaksi Baru')
                    ->mutateFormDataUsing(function (array $data): array {
                        // balance_before dari saldo rekening (parent record)
                        /** @var \App\Models\SavingAccount $account */
                        $account = $this->getOwnerRecord();
                        $data['balance_before'] = (float) ($account->balance ?? 0);
                        $data['balance_after'] = $data['balance_before'];
                        $data['confirmation_status'] = 'pending';
                        $data['processed_by'] = null;
                        $data['cooperative_id'] = \Illuminate\Support\Facades\Auth::id() ? (\App\Models\User::find(\Illuminate\Support\Facades\Auth::id())->cooperative_id ?? null) : null;

                        // reference_number jika belum ada
                        if (empty($data['reference_number'])) {
                            $data['reference_number'] = \App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm::generateReferenceNumber();
                        }

                        return $data;
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Export Transaksi selected')
                        ->exporter(SavingTransactionExporter::class)
                        ->icon('heroicon-m-arrow-up-tray'),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn(Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
