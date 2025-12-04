<?php

namespace App\Filament\Resources\Members\Tables;

use App\Filament\Exports\MemberExporter;
use App\Filament\Imports\MemberImporter;
use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkRejectMemberAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\ImportAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('profile_photo')
                    ->label('Foto Profil')
                    ->imageHeight(40)
                    ->circular()
                    ->disk('public')
                    ->defaultImageUrl(fn($record) => match ($record->gender ?? null) {
                        'male' => asset('assets/images/man.jpeg'),
                        'female' => asset('assets/images/girl.jpeg'),
                        default => asset('assets/images/man.jpeg'),
                    }),
                TextColumn::make('full_name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member_number')
                    ->label('Nomor Anggota')
                    ->placeholder('Belum memiliki nomor anggota')
                    ->copyable()
                    ->copyMessage('Nomor anggota disalin!')
                    ->copyMessageDuration(1500)
                    ->icon('heroicon-o-clipboard-document')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('gender')
                    ->label('Jenis Kelamin')
                    ->sortable()
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'male' => 'info',
                        'female' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'male' => 'Laki-laki',
                        'female' => 'Perempuan',
                        default => $state,
                    }),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->formatStateUsing(function ($state) {
                        if (!$state || strlen($state) < 6) {
                            return $state;
                        }
                        // Show first 3 and last 4 digits, mask the rest
                        $start = substr($state, 0, 3);
                        $end = substr($state, -4);
                        $masked = str_repeat('*', strlen($state) - 7);
                        return $start . $masked . $end;
                    }),
                TextColumn::make('phone')
                    ->label('No. Telepon')
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label('Email')
                    ->placeholder('Tidak diisi')
                    ->searchable(),
                TextColumn::make('membership_status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn(string $state): string => match ($state) {
                        'active' => 'heroicon-o-check-badge',
                        'inactive' => 'heroicon-o-x-circle',
                        'suspended' => 'heroicon-o-exclamation-triangle',
                        'resigned' => 'heroicon-o-arrow-left-on-rectangle',
                        'pending' => 'heroicon-o-clock',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->color(fn(string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'danger',
                        'resigned' => 'warning',
                        'pending' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'inactive' => 'Tidak Aktif',
                        'suspended' => 'Ditangguhkan',
                        'resigned' => 'Keluar',
                        'pending' => 'Menunggu Persetujuan',
                        default => $state,
                    }),
                TextColumn::make('join_date')
                    ->label('Tanggal Bergabung')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('resign_date')
                    ->label('Tanggal Keluar')
                    ->placeholder('Anggota masih aktif')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('membership_status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu Persetujuan',
                        'active' => 'Aktif',
                        'inactive' => 'Tidak Aktif',
                        'suspended' => 'Ditangguhkan',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ApproveMemberAction::make(),
                    RejectMemberAction::make(),
                ])
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(MemberExporter::class)
                    ->icon('heroicon-m-arrow-up-tray'),
                ImportAction::make()
                    ->importer(MemberImporter::class)
                    ->icon('heroicon-m-arrow-down-tray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Export anggota selected')
                        ->exporter(MemberExporter::class)
                        ->icon('heroicon-m-arrow-down-tray'),
                    BulkApproveMemberAction::make(),
                    BulkRejectMemberAction::make(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
