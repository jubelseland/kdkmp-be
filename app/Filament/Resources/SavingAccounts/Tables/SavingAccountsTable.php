<?php

namespace App\Filament\Resources\SavingAccounts\Tables;

use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Models\Member;
use App\Models\SavingAccount;
use Filament\Actions\Action;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SavingAccountsTable
{
    public static function configure(Table $table): Table
    {
        // Tab "Semua Rekening" dikelompokkan per anggota; di tab per jenis tiap anggota cuma satu baris.
        $isGrouped = fn (ListSavingAccounts $livewire): bool => ($livewire->activeTab ?? 'all') === 'all';

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member', 'savingType']))
            ->defaultGroup(fn (ListSavingAccounts $livewire): ?Group => $isGrouped($livewire) ? self::memberGroup() : null)
            ->groupingSettingsHidden()
            // 30 baris = 10 anggota dengan 3 jenis simpanan, jadi grup tidak terpotong halaman.
            ->paginationPageOptions([15, 30, 60])
            ->defaultPaginationPageOption(30)
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn ($record) => $record->member?->member_number)
                    ->hidden($isGrouped)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('savingType.name')
                    ->label('Jenis Simpanan')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('account_number')
                    ->label('No. Rekening')
                    // Sekalian mencari nama dan nomor anggota, karena kolom anggota tersembunyi saat berkelompok.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query) => $query
                        ->where('account_number', 'like', "%{$search}%")
                        ->orWhereIn('member_id', Member::query()->select('id')
                            ->where('full_name', 'like', "%{$search}%")
                            ->orWhere('member_number', 'like', "%{$search}%")))),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->summarize(Sum::make()
                        ->label('Total')
                        ->formatStateUsing(fn ($state): string => 'Rp '.number_format((float) $state, 0, ',', '.'))),
                TextColumn::make('total_deposits')
                    ->label('Total Setoran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('total_withdrawals')
                    ->label('Total Penarikan')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),
            ])
            // Filter jenis simpanan dihapus karena sudah ada sebagai tab di atas tabel. Aksi massal
            // dibuang: rekening berisi saldo anggota, jadi hapus hanya lewat halaman Ubah per rekening.
            ->filters([
                TrashedFilter::make(),
            ])
            // Baris sudah bisa diklik, tombol ini hanya memperjelas jalan masuk ke mutasi dan setoran rekening.
            ->recordActions([
                Action::make('mutasi')
                    ->label('Mutasi')
                    ->icon('heroicon-o-queue-list')
                    ->color('gray')
                    ->url(fn (SavingAccount $record): string => SavingAccountResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    private static function memberGroup(): Group
    {
        return Group::make('member_id')
            ->titlePrefixedWithLabel(false)
            ->getTitleFromRecordUsing(fn (SavingAccount $record): string => "{$record->member?->full_name} — {$record->member?->member_number}")
            // Urut menurut nama anggota, bukan id; id dipakai agar nama kembar tidak tercampur.
            ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query
                ->orderBy(Member::query()->select('full_name')->whereColumn('members.id', 'saving_accounts.member_id'), $direction)
                ->orderBy('member_id', $direction)
                ->orderBy('saving_type_id'))
            ->collapsible();
    }
}
