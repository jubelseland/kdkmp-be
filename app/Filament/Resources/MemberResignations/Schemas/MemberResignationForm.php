<?php

namespace App\Filament\Resources\MemberResignations\Schemas;

use App\Models\Member;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MemberResignationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pengajuan')
                    ->schema([
                        Select::make('member_id')
                            ->label('Anggota')
                            ->options(function () {
                                return Member::where('membership_status', 'active')
                                    ->get()
                                    ->pluck(
                                        fn ($member) => "{$member->full_name} ({$member->member_number})",
                                        'id'
                                    );
                            })
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabled(fn ($record) => $record !== null)
                            ->dehydrated()
                            ->helperText('Hanya menampilkan anggota yang statusnya aktif'),
                        Textarea::make('reason')
                            ->label('Alasan Pengunduran Diri')
                            ->placeholder('Masukkan alasan pengunduran diri')
                            ->required()
                            ->rows(4)
                            ->minLength(10)
                            ->maxLength(1000)
                            ->helperText('Minimal 10 karakter, maksimal 1000 karakter')
                            ->disabled(fn ($record) => $record && $record->status !== 'pending')
                            ->dehydrated(),
                        DatePicker::make('request_date')
                            ->label('Tanggal Pengajuan')
                            ->default(now())
                            ->required()
                            ->disabled(fn ($record) => $record !== null)
                            ->dehydrated(),
                    ])
                    ->columns(1),

                Section::make('Status & Persetujuan')
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'pending' => 'Menunggu Persetujuan',
                                'approved' => 'Disetujui',
                                'rejected' => 'Ditolak',
                            ])
                            ->default('pending')
                            ->required()
                            // Status hanya berubah lewat tombol Setujui/Tolak agar simpanan dan status anggota ikut diproses.
                            ->disabled()
                            ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                        DatePicker::make('approval_date')
                            ->label('Tanggal Persetujuan')
                            ->visible(fn ($record) => $record && $record->status !== 'pending')
                            ->disabled()
                            ->dehydrated(),
                        Select::make('approved_by')
                            ->label('Disetujui Oleh')
                            ->relationship('approvedBy', 'name')
                            ->searchable()
                            ->preload()
                            ->visible(fn ($record) => $record && $record->status !== 'pending')
                            ->disabled()
                            ->dehydrated(),
                        Textarea::make('approval_notes')
                            ->label('Catatan Persetujuan/Penolakan')
                            ->placeholder('Masukkan catatan persetujuan atau penolakan')
                            ->rows(3)
                            ->visible(fn ($record) => $record && $record->status !== 'pending')
                            ->disabled(fn ($record) => $record && $record->status !== 'pending')
                            ->dehydrated(),
                        DatePicker::make('resign_date')
                            ->label('Tanggal Efektif Pengunduran Diri')
                            ->visible(fn ($record) => $record && $record->status === 'approved')
                            ->disabled()
                            ->dehydrated(),
                    ])
                    ->columns(2)
                    ->visible(fn ($record) => $record !== null),
            ])->columns(1);
    }
}
