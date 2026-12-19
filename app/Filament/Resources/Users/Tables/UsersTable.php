<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Affiliation;
use App\Filament\Actions\ImpersonateUser;
use App\Filament\Resources\Users\Actions\UserStatusActions;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->placeholder('-')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('affiliation')
                    ->label('Jenis akun')
                    ->formatStateUsing(fn (?Affiliation $state): string => $state?->label() ?? '—')
                    ->badge()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('assignedRoles.name')
                    ->label('Peran')
                    ->placeholder('Belum ada peran')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        User::STATUS_PENDING => 'Menunggu',
                        User::STATUS_APPROVED => 'Disetujui',
                        User::STATUS_REJECTED => 'Ditolak',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state) => match ($state) {
                        User::STATUS_APPROVED => 'success',
                        User::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('updated_at')
                    ->dateTime('d M Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('affiliation')
                    ->label('Jenis akun')
                    ->options(collect(Affiliation::cases())->mapWithKeys(
                        fn (Affiliation $affiliation): array => [$affiliation->value => $affiliation->label()]
                    )),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        User::STATUS_PENDING => 'Menunggu',
                        User::STATUS_APPROVED => 'Disetujui',
                        User::STATUS_REJECTED => 'Ditolak',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Di luar menu agar tombol status langsung terlihat tanpa membuka menu aksi.
                UserStatusActions::approve(),
                UserStatusActions::reject(),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ImpersonateUser::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    UserStatusActions::approveBulk(),
                    UserStatusActions::rejectBulk(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
