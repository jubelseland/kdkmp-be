<?php

namespace App\Filament\Resources\ChartOfAccounts\Tables;

use App\Models\ChartOfAccount;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChartOfAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->checkIfRecordIsSelectableUsing(fn (ChartOfAccount $record): bool => Filament::getTenant() === null || ! $record->isGlobal())
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->sortable()
                    ->searchable()
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('name')
                    ->label('Nama Akun')
                    ->sortable()
                    ->searchable()
                    ->wrap()
                    ->formatStateUsing(function ($state, $record) {
                        // Indent berdasarkan level untuk hierarki visual
                        $indent = str_repeat('  ', ($record->level - 1));

                        return $indent.$state;
                    }),

                TextColumn::make('cooperative.name')
                    ->label('Lingkup')
                    ->badge()
                    ->placeholder('Global')
                    ->color(fn (?string $state): string => $state ? 'info' : 'gray')
                    ->toggleable(),

                TextColumn::make('account_type')
                    ->label('Tipe')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'asset' => 'Aset',
                        'liability' => 'Liabilitas',
                        'equity' => 'Ekuitas',
                        'revenue' => 'Pendapatan',
                        'expense' => 'Beban',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'asset' => 'success',
                        'liability' => 'warning',
                        'equity' => 'info',
                        'revenue' => 'primary',
                        'expense' => 'danger',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('category')
                    ->label('Kategori')
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color('info')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('normal_balance')
                    ->label('Saldo Normal')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'debit' => 'Debit',
                        'credit' => 'Kredit',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'debit' => 'success',
                        'credit' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('cash_flow_category')
                    ->label('Arus Kas')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cash_equivalent' => 'Kas / Setara Kas',
                        'operating' => 'Operasi',
                        'investing' => 'Investasi',
                        'financing' => 'Pendanaan',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'cash_equivalent' => 'primary',
                        'operating' => 'success',
                        'investing' => 'warning',
                        'financing' => 'info',
                        default => 'gray',
                    })
                    ->placeholder('-')
                    ->tooltip(fn ($state) => match ($state) {
                        'cash_equivalent' => 'Akun Kas/Bank itu sendiri (untuk validasi saldo akhir)',
                        'operating' => 'Transaksi operasional yang berpasangan dengan Kas/Bank',
                        'investing' => 'Transaksi investasi yang berpasangan dengan Kas/Bank',
                        'financing' => 'Transaksi pendanaan yang berpasangan dengan Kas/Bank',
                        default => null,
                    }),

                TextColumn::make('parent.name')
                    ->label('Akun Induk')
                    ->sortable()
                    ->searchable()
                    ->formatStateUsing(function ($state, $record) {
                        if ($state) {
                            return "{$record->parent->code} - {$state}";
                        }

                        return '-';
                    })
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('level')
                    ->label('Level')
                    ->sortable()
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('is_locked')
                    ->label('Terkunci')
                    ->boolean()
                    ->trueIcon('heroicon-o-lock-closed')
                    ->falseIcon('heroicon-o-lock-open')
                    ->trueColor('danger')
                    ->falseColor('success')
                    ->tooltip('Akun terkunci jika sudah ada transaksi')
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('is_active')
                    ->label('Status')
                    ->boolean(),
            ])
            ->defaultSort(function (Builder $query): Builder {
                return $query->orderBy('account_type')
                    ->orderBy('level')
                    ->orderBy('order')
                    ->orderBy('code');
            })
            ->filters([
                SelectFilter::make('account_type')
                    ->label('Tipe Akun')
                    ->options([
                        'asset' => 'Aset',
                        'liability' => 'Liabilitas',
                        'equity' => 'Ekuitas',
                        'revenue' => 'Pendapatan',
                        'expense' => 'Beban',
                    ]),

                SelectFilter::make('normal_balance')
                    ->label('Saldo Normal')
                    ->options([
                        'debit' => 'Debit',
                        'credit' => 'Kredit',
                    ]),

                SelectFilter::make('parent_id')
                    ->label('Akun Induk')
                    ->relationship(
                        'parent',
                        'name',
                        modifyQueryUsing: function ($query) {
                            $cooperativeId = Filament::getTenant()?->id;

                            return $query
                                ->when($cooperativeId, fn ($q) => $q->forCooperative($cooperativeId))
                                ->whereNull('parent_id')
                                ->orderBy('code');
                        }
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('cash_flow_category')
                    ->label('Kategori Arus Kas')
                    ->options([
                        'cash_equivalent' => 'Kas / Setara Kas',
                        'operating' => 'Operasi',
                        'investing' => 'Investasi',
                        'financing' => 'Pendanaan',
                    ]),

                SelectFilter::make('category')
                    ->label('Kategori Laporan')
                    ->options([
                        'Aset Lancar' => 'Aset Lancar',
                        'Aset Tetap' => 'Aset Tetap',
                        'Aset Tak Berwujud' => 'Aset Tak Berwujud',
                        'Kewajiban Jk Pendek' => 'Kewajiban Jk Pendek',
                        'Kewajiban Jk Panjang' => 'Kewajiban Jk Panjang',
                        'Ekuitas' => 'Ekuitas',
                        'Pendapatan Operasional' => 'Pendapatan Operasional',
                        'Pendapatan Non Operasional' => 'Pendapatan Non Operasional',
                        'Harga Pokok Penjualan' => 'Harga Pokok Penjualan',
                        'Beban Operasional' => 'Beban Operasional',
                        'Beban Perkoperasian' => 'Beban Perkoperasian',
                        'Beban Lain-lain' => 'Beban Lain-lain',
                    ])
                    ->searchable(),

                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (ChartOfAccount $record): bool => Filament::getTenant() === null || ! $record->isGlobal()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('delete')
                        ->label('Hapus')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus Akun')
                        ->modalDescription('Apakah Anda yakin ingin menghapus akun yang dipilih?')
                        ->action(function ($records) {
                            $cannotDelete = [];
                            $canDelete = [];

                            // Pisahkan records yang bisa dan tidak bisa dihapus
                            foreach ($records as $record) {
                                if (Filament::getTenant() && $record->isGlobal()) {
                                    $cannotDelete[] = [
                                        'name' => $record->name,
                                        'code' => $record->code,
                                        'reason' => 'akun global tidak dapat dihapus dari panel koperasi',
                                    ];

                                    continue;
                                }

                                if (! $record->canBeDeleted()) {
                                    $reason = $record->is_locked
                                        ? 'sudah terkunci (memiliki transaksi)'
                                        : 'memiliki sub-akun';
                                    $cannotDelete[] = [
                                        'name' => $record->name,
                                        'code' => $record->code,
                                        'reason' => $reason,
                                    ];
                                } else {
                                    $canDelete[] = $record;
                                }
                            }

                            // Tampilkan notifikasi jika ada yang tidak bisa dihapus
                            if (! empty($cannotDelete)) {
                                $details = collect($cannotDelete)->map(function ($item) {
                                    return "• {$item['name']} ({$item['code']}) - {$item['reason']}";
                                })->implode("\n");

                                $message = count($cannotDelete) === 1
                                    ? "Akun berikut tidak dapat dihapus:\n\n{$details}"
                                    : "Beberapa akun tidak dapat dihapus:\n\n{$details}";

                                Notification::make()
                                    ->title('Gagal Menghapus Akun')
                                    ->body($message)
                                    ->danger()
                                    ->send();
                            }

                            // Hapus hanya records yang bisa dihapus
                            if (! empty($canDelete)) {
                                foreach ($canDelete as $record) {
                                    $record->delete();
                                }

                                $successMessage = count($canDelete) === 1
                                    ? '1 akun berhasil dihapus'
                                    : count($canDelete).' akun berhasil dihapus';

                                Notification::make()
                                    ->title('Berhasil')
                                    ->body($successMessage)
                                    ->success()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
