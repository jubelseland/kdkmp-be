<?php

namespace App\Filament\Resources\Cooperatives\Tables;

use App\Filament\Imports\CooperativeImporter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\ImportAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CooperativesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                /** @var \App\Models\User|null $user */
                $user = Auth::user();

                if (!$user) {
                    return;
                }

                // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
                $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                    || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));

                // Admin koperasi hanya bisa melihat koperasinya sendiri
                if (!$isSuperAdmin && $user->cooperative_id) {
                    $query->where('id', $user->cooperative_id);
                }
            })
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->disk('public')
                    ->imageHeight(40)
                    ->circular(),
                TextColumn::make('name')
                    ->label('Nama Koperasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('village.name')
                    ->label('Desa/Kelurahan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable(),
                TextColumn::make('legal_number')
                    ->label('Nomor Badan Hukum')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Nomor Telepon')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email Koperasi')
                    ->searchable(),
                TextColumn::make('established_date')
                    ->label('Tanggal Berdiri')
                    ->date('d M Y')
                    ->sortable(),
                SelectColumn::make('status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Ditangguhkan',
                    ])
                    ->selectablePlaceholder(false),
                TextColumn::make('created_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->headerActions([
                ImportAction::make()
                    ->importer(CooperativeImporter::class)
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(function () {
                        /** @var \App\Models\User|null $user */
                        $user = Auth::user();

                        if (!$user) {
                            return false;
                        }

                        // Hanya super admin yang bisa import
                        return (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                            || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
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
