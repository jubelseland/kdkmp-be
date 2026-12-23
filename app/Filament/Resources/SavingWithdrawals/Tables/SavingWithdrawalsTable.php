<?php

namespace App\Filament\Resources\SavingWithdrawals\Tables;

use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Services\SavingWithdrawalService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SavingWithdrawalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member', 'savingAccount.savingType', 'memberBankAccount']))
            ->columns([
                TextColumn::make('bank_reference_number')
                    ->label('Nomor Permintaan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn ($record) => $record->member->member_number)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('savingAccount.account_number')
                    ->label('Rekening Simpanan')
                    ->description(fn ($record) => $record->savingAccount->savingType->name)
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('memberBankAccount.bank_name')
                    ->label('Bank')
                    ->description(fn ($record) => $record->memberBankAccount?->account_number)
                    ->placeholder('Tunai')
                    ->searchable(),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->placeholder('Tidak ada alasan')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'requested' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'disbursed' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'requested' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'disbursed' => 'heroicon-o-banknotes',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'requested' => 'Menunggu Persetujuan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('request_date')
                    ->label('Tanggal Permintaan')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('approval_date')
                    ->label('Tanggal Persetujuan')
                    ->placeholder('Belum disetujui')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->placeholder('Belum dicairkan')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursement_method')
                    ->label('Cara Pencairan')
                    ->placeholder('Ditentukan saat cair')
                    ->formatStateUsing(fn (string $state): string => self::methodLabel($state))
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('approvedBy.name')
                    ->label('Disetujui Oleh')
                    ->placeholder('Belum disetujui')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursedBy.name')
                    ->label('Dicairkan Oleh')
                    ->placeholder('Belum dicairkan')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'requested' => 'Menunggu Persetujuan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'disbursed' => 'Dicairkan',
                    ])
                    ->multiple(),

                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->relationship('member', 'full_name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('saving_type_id')
                    ->label('Jenis Simpanan')
                    ->options(fn () => SavingType::query()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->query(function ($query, array $data) {
                        return $query->when(
                            $data['value'],
                            fn ($query, $savingTypeId) => $query->whereHas('savingAccount', function ($query) use ($savingTypeId) {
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
                                fn ($query, $date) => $query->whereDateFrom('request_date', $date)
                            )
                            ->when(
                                $data['request_date_to'],
                                fn ($query, $date) => $query->whereDateUntil('request_date', $date)
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordAction('view')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->label('Lihat Detail')
                        ->modalHeading(fn (SavingWithdrawal $record): string => 'Penarikan '.$record->bank_reference_number)
                        ->schema(self::detailEntries()),
                    Action::make('approve')
                        ->authorize('update')
                        ->label('Setujui')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn ($record) => $record && $record->status === 'requested')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Penarikan Simpanan')
                        ->modalDescription(fn (SavingWithdrawal $record): string => sprintf(
                            'Setujui penarikan Rp %s oleh %s? Saldo yang bisa ditarik saat ini Rp %s. Tujuan: %s.',
                            number_format((float) $record->amount, 0, ',', '.'),
                            $record->member?->full_name ?? 'anggota',
                            number_format((float) $record->savingAccount?->availableForWithdrawal(exceptWithdrawalId: $record->id), 0, ',', '.'),
                            $record->memberBankAccount
                                ? "{$record->memberBankAccount->bank_name} {$record->memberBankAccount->account_number}"
                                : 'tunai',
                        ))
                        ->action(function ($record, array $data) {
                            try {
                                app(SavingWithdrawalService::class)->approve($record, Auth::id());

                                Notification::make()
                                    ->title('Penarikan Disetujui')
                                    ->body('Penarikan simpanan telah disetujui')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Gagal')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('reject')
                        ->authorize('update')
                        ->label(fn ($record): string => $record?->status === 'approved' ? 'Batalkan Persetujuan' : 'Tolak')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn ($record) => $record && in_array($record->status, ['requested', 'approved'], true) && ! $record->isFromResignation())
                        ->requiresConfirmation()
                        ->modalHeading(fn ($record): string => $record?->status === 'approved' ? 'Batalkan Penarikan yang Sudah Disetujui' : 'Tolak Permintaan Penarikan Simpanan')
                        ->modalDescription('Penarikan akan berstatus ditolak dan anggota diberi tahu. Saldo rekening tidak berubah.')
                        ->form([
                            Textarea::make('approval_notes')
                                ->label('Alasan')
                                ->placeholder('Masukkan alasannya')
                                ->required()
                                ->rows(3),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                app(SavingWithdrawalService::class)->reject(
                                    $record,
                                    $data['approval_notes'],
                                    Auth::id(),
                                );

                                Notification::make()
                                    ->title('Penarikan Ditolak')
                                    ->body('Penarikan simpanan telah ditolak')
                                    ->danger()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Gagal')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('disburse')
                        ->authorize('update')
                        ->label('Cairkan')
                        ->icon('heroicon-m-banknotes')
                        ->color('info')
                        ->visible(fn ($record) => $record && $record->status === 'approved')
                        ->requiresConfirmation()
                        ->modalHeading('Cairkan Penarikan Simpanan')
                        ->modalDescription('Apakah Anda yakin ingin mencairkan penarikan simpanan ini?')
                        ->form([
                            Select::make('disbursement_method')
                                ->label('Metode Pencairan')
                                ->options(fn (SavingWithdrawal $record): array => $record->member_bank_account_id
                                    ? ['cash' => 'Tunai', 'transfer' => 'Transfer']
                                    : ['cash' => 'Tunai'])
                                ->default(fn (SavingWithdrawal $record): ?string => $record->disbursement_method ?? ($record->member_bank_account_id ? null : 'cash'))
                                ->required(),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                app(SavingWithdrawalService::class)->disburse($record, $data, Auth::id());

                                Notification::make()
                                    ->title('Penarikan Dicairkan')
                                    ->body('Penarikan simpanan telah dicairkan, saldo rekening diperbarui, dan transaksi telah dicatat')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Gagal')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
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

    private static function methodLabel(string $method): string
    {
        return $method === 'cash' ? 'Tunai' : 'Transfer';
    }

    /** @return array<int, Section> */
    private static function detailEntries(): array
    {
        $rupiah = fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.');
        $status = ['requested' => 'Menunggu Persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'disbursed' => 'Dicairkan', 'cancelled' => 'Dibatalkan'];

        return [
            Section::make('Pengajuan')->columns(2)->schema([
                TextEntry::make('member.full_name')->label('Anggota'),
                TextEntry::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state): string => $status[$state] ?? $state),
                TextEntry::make('savingAccount.account_number')->label('Rekening Simpanan'),
                TextEntry::make('savingAccount.savingType.name')->label('Jenis Simpanan'),
                TextEntry::make('amount')->label('Jumlah')->formatStateUsing($rupiah),
                TextEntry::make('request_date')->label('Tanggal Permintaan')->date('d M Y'),
                TextEntry::make('disbursement_method')->label('Cara Pencairan')->placeholder('Ditentukan saat cair')->formatStateUsing(fn (string $state): string => self::methodLabel($state)),
                TextEntry::make('destination')->label('Rekening Tujuan')->placeholder('Tidak ada (tunai)')->state(fn (SavingWithdrawal $record): ?string => $record->memberBankAccount
                    ? "{$record->memberBankAccount->bank_name} {$record->memberBankAccount->account_number} ({$record->memberBankAccount->account_holder_name})"
                    : null),
                TextEntry::make('reason')->label('Alasan Penarikan')->placeholder('Tidak ada alasan')->columnSpanFull(),
            ]),
            Section::make('Proses')->columns(2)->schema([
                TextEntry::make('approvedBy.name')->label('Diproses Oleh')->placeholder('Belum diproses'),
                TextEntry::make('approval_date')->label('Tanggal Diproses')->date('d M Y')->placeholder('-'),
                TextEntry::make('approval_notes')->label('Catatan / Alasan Penolakan')->placeholder('-')->columnSpanFull(),
                TextEntry::make('disbursedBy.name')->label('Dicairkan Oleh')->placeholder('Belum dicairkan'),
                TextEntry::make('disbursement_date')->label('Tanggal Pencairan')->date('d M Y')->placeholder('-'),
            ]),
        ];
    }
}
