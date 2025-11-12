<?php

namespace App\Filament\Resources\ChartOfAccounts\Tables;

use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChartOfAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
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
                        return $indent . $state;
                    }),

                TextColumn::make('account_type')
                    ->label('Tipe')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn($state) => match ($state) {
                        'asset' => 'Aset',
                        'liability' => 'Liabilitas',
                        'equity' => 'Ekuitas',
                        'revenue' => 'Pendapatan',
                        'expense' => 'Beban',
                        default => $state,
                    })
                    ->color(fn($state) => match ($state) {
                        'asset' => 'success',
                        'liability' => 'warning',
                        'equity' => 'info',
                        'revenue' => 'primary',
                        'expense' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('normal_balance')
                    ->label('Saldo Normal')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn($state) => match ($state) {
                        'debit' => 'Debit',
                        'credit' => 'Kredit',
                        default => $state,
                    })
                    ->color(fn($state) => match ($state) {
                        'debit' => 'success',
                        'credit' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('category')
                    ->label('Kategori')
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color('info')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('cash_flow_category')
                    ->label('Arus Kas')
                    ->sortable()
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'Operasional' => 'success',
                        'Investasi' => 'warning',
                        'Pendanaan' => 'info',
                        default => 'gray',
                    })
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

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

                ToggleColumn::make('is_active')
                    ->label('Status'),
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
                        modifyQueryUsing: fn($query) =>
                        $query->whereNull('parent_id')->orderBy('code')
                    )
                    ->searchable()
                    ->preload(),

                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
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
                                if (!$record->canBeDeleted()) {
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
                            if (!empty($cannotDelete)) {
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
                            if (!empty($canDelete)) {
                                foreach ($canDelete as $record) {
                                    $record->delete();
                                }

                                $successMessage = count($canDelete) === 1
                                    ? '1 akun berhasil dihapus'
                                    : count($canDelete) . ' akun berhasil dihapus';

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
