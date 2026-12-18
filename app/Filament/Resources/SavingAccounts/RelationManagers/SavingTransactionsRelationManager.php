<?php

namespace App\Filament\Resources\SavingAccounts\RelationManagers;

use App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm;
use App\Helpers\NumberGenerator;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Services\SavingTransactionSettlementService;
use App\Support\UploadHelper;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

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
                                    return SavingTransactionForm::generateReferenceNumber();
                                }),
                            ToggleButtons::make('transaction_type')
                                ->label('Jenis Transaksi')
                                ->options(fn (?SavingTransaction $record): array => $this->transactionTypeOptions($record))
                                ->colors([
                                    'pokok' => 'primary',
                                    'wajib' => 'info',
                                    'sukarela' => 'success',
                                    'jasa' => 'warning',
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
                            SavingTransactionForm::amountInput(fn (): SavingAccount => $this->getOwnerRecord()),
                        ]),

                    Step::make('payment_method')
                        ->label('Metode Pembayaran')
                        ->icon('heroicon-o-credit-card')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih metode pembayaran')
                        ->schema([
                            Select::make('payment_method_id')
                                ->label('Metode Pembayaran')
                                ->relationship(
                                    'paymentMethod',
                                    'name',
                                    fn (Builder $query, ?SavingTransaction $record): Builder => SavingTransactionForm::selectablePaymentMethods($query, $record),
                                )
                                ->searchable()
                                ->preload()
                                ->required(),
                            FileUpload::make('transfer_proof')
                                ->label('Bukti Transfer')
                                ->image()
                                ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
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

    /**
     * Setoran hanya boleh sesuai jenis rekeningnya. Data lama tetap ditampilkan apa adanya.
     *
     * @return array<string, string>
     */
    private function transactionTypeOptions(?SavingTransaction $record): array
    {
        $labels = [
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            'sukarela' => 'Simpanan Sukarela',
            'penarikan' => 'Penarikan',
            'jasa' => 'Jasa Simpanan',
        ];
        $savingType = $this->getOwnerRecord()->savingType;
        $allowed = [NumberGenerator::resolveSavingTransactionType((string) $savingType?->name)];

        if ($savingType?->is_withdrawable !== false) {
            $allowed[] = 'penarikan';
        }

        if ($record) {
            $allowed[] = $record->transaction_type;
        }

        return array_intersect_key($labels, array_flip($allowed));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // balance_before dari saldo rekening (parent record)
        /** @var SavingAccount $account */
        $account = $this->getOwnerRecord();
        $data['balance_before'] = (float) ($account->balance ?? 0);
        $data['balance_after'] = $data['balance_before'];
        $data['confirmation_status'] = 'pending';
        $data['processed_by'] = null;
        $data['cooperative_id'] = Auth::id() ? (User::find(Auth::id())->cooperative_id ?? null) : null;

        // reference_number jika belum ada
        if (empty($data['reference_number'])) {
            $data['reference_number'] = SavingTransactionForm::generateReferenceNumber();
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
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('balance_before')
                    ->label('Saldo Sebelum')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('balance_after')
                    ->label('Saldo Sesudah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->searchable()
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
                        'pending' => 'Menunggu',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                    ]),
                Filter::make('transaction_date')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDateFrom('transaction_date', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDateUntil('transaction_date', $date));
                    }),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('approve')
                        ->authorize('update')
                        ->label('Setujui')
                        ->icon('heroicon-m-check-circle')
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
                        ->icon('heroicon-m-x-circle')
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
                                    ->danger()
                                    ->send();
                            }
                        }),
                ]),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Transaksi Baru')
                    ->icon('heroicon-m-plus-circle')
                    ->modalHeading('Transaksi Baru')
                    ->mutateFormDataUsing(function (array $data): array {
                        // balance_before dari saldo rekening (parent record)
                        /** @var SavingAccount $account */
                        $account = $this->getOwnerRecord();
                        $data['balance_before'] = (float) ($account->balance ?? 0);
                        $data['balance_after'] = $data['balance_before'];
                        $data['confirmation_status'] = 'pending';
                        $data['processed_by'] = null;
                        $data['cooperative_id'] = Auth::id() ? (User::find(Auth::id())->cooperative_id ?? null) : null;

                        // reference_number jika belum ada
                        if (empty($data['reference_number'])) {
                            $data['reference_number'] = SavingTransactionForm::generateReferenceNumber();
                        }

                        return $data;
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
