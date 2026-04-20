<?php

namespace App\Filament\Resources\Cooperatives\Tables;

use App\Enums\CooperativeType;
use App\Support\MediaUrl;
use App\Filament\Imports\CooperativeImporter;
use App\Models\User;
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
                /** @var User|null $user */
                $user = Auth::user();

                if (! $user) {
                    return;
                }

                // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
                $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                    || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));

                // Admin koperasi hanya bisa melihat koperasinya sendiri
                if (! $isSuperAdmin && $user->cooperative_id) {
                    $query->where('id', $user->cooperative_id);
                }
            })
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->logo))
                    ->imageHeight(40)
                    ->defaultImageUrl(fn($record) => match ($record->type ?? null) {
                        CooperativeType::Umum => url('/assets/logos/logo-koperasi.png'),
                        default => url('/assets/logos/logo-kdkmp.png'),
                    }),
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
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('legal_number')
                    ->label('Nomor Badan Hukum')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('phone')
                    ->label('Nomor Telepon')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('email')
                    ->label('Email Koperasi')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('established_date')
                    ->label('Tanggal Berdiri')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('Belum diisi'),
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
                        /** @var User|null $user */
                        $user = Auth::user();

                        if (! $user) {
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
