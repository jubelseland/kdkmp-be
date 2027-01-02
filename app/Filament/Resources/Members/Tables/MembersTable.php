<?php

namespace App\Filament\Resources\Members\Tables;

use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkRejectMemberAction;
use App\Filament\Resources\Members\Actions\DeactivateMemberAction;
use App\Filament\Resources\Members\Actions\GrantManagerAccessAction;
use App\Filament\Resources\Members\Actions\ReactivateMemberAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use App\Filament\Resources\Members\Actions\ResetMemberPaymentPinAction;
use App\Filament\Resources\Members\Actions\UnlockMemberPaymentPinAction;
use App\Filament\Resources\Members\Schemas\MemberEmploymentFields;
use App\Support\MediaUrl;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->profile_photo))
                    ->defaultImageUrl(fn ($record) => match ($record->gender ?? null) {
                        'male' => asset('assets/images/img-man.jpeg'),
                        'female' => asset('assets/images/img-girl.jpeg'),
                        default => asset('assets/images/img-man.jpeg'),
                    }),
                // Nama dan nomor anggota dalam satu kolom agar tabel tidak terlalu lebar.
                TextColumn::make('full_name')
                    ->label('Nama')
                    ->description(fn ($record): string => filled($record->member_number)
                        ? 'No. '.$record->member_number
                        : 'Belum memiliki nomor anggota')
                    ->searchable(['full_name', 'member_number'])
                    ->sortable(),
                TextColumn::make('gender')
                    ->label('Jenis Kelamin')
                    ->sortable()
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'male' => 'info',
                        'female' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'male' => 'Laki-laki',
                        'female' => 'Perempuan',
                        default => (string) $state,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->formatStateUsing(function ($state) {
                        if (! $state || strlen($state) < 6) {
                            return $state;
                        }
                        // Show first 3 and last 4 digits, mask the rest
                        $start = substr($state, 0, 3);
                        $end = substr($state, -4);
                        $masked = str_repeat('*', strlen($state) - 7);

                        return $start.$masked.$end;
                    }),
                TextColumn::make('phone')
                    ->label('Kontak')
                    ->description(fn ($record): string => $record->user?->email ?: 'Email tidak diisi')
                    // Cari telepon atau email akun. Kolom relasi di dalam array tidak didukung Filament.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user): Builder => $user->where('email', 'like', "%{$search}%"))),
                MemberEmploymentFields::tableColumn(),
                TextColumn::make('membership_status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (string $state): string => match ($state) {
                        'active' => 'heroicon-o-check-badge',
                        'inactive' => 'heroicon-o-x-circle',
                        'suspended' => 'heroicon-o-exclamation-triangle',
                        'resigned' => 'heroicon-o-arrow-left-on-rectangle',
                        'pending' => 'heroicon-o-clock',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'danger',
                        'resigned' => 'warning',
                        'pending' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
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
                    ->placeholder('-')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // Email dibaca dari relasi user di kolom Kontak; harus dimuat eksplisit (lazy loading dilarang).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(MemberEmploymentFields::enabled() ? ['user', 'employment.agency'] : ['user']))
            ->defaultSort('created_at', 'desc')
            // Filter status dihapus karena sudah ada sebagai tab di atas tabel.
            ->filters([
                ...MemberEmploymentFields::tableFilters(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    GrantManagerAccessAction::make(),
                    ApproveMemberAction::make(),
                    RejectMemberAction::make(),
                    DeactivateMemberAction::make(),
                    ReactivateMemberAction::make(),
                    UnlockMemberPaymentPinAction::make(),
                    ResetMemberPaymentPinAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkApproveMemberAction::make(),
                    BulkRejectMemberAction::make(),
                ]),
            ]);
    }
}
