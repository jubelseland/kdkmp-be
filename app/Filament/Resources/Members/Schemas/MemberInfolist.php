<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Support\MediaUrl;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class MemberInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Tabs::make('Data Anggota')
                    ->tabs([
                        // Tab 1: Data Pribadi
                        Tab::make('Data Pribadi')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Section::make('Informasi Dasar')
                                    ->description('Data identitas utama anggota')
                                    ->icon('heroicon-o-identification')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('full_name')
                                                    ->label('Nama Lengkap')
                                                    ->size('lg')
                                                    ->weight('bold')
                                                    ->color('primary'),
                                                TextEntry::make('member_number')
                                                    ->label('Nomor Anggota')
                                                    ->copyable()
                                                    ->copyMessage('Nomor anggota disalin!')
                                                    ->icon('heroicon-o-clipboard-document')
                                                    ->badge()
                                                    ->color('info'),
                                            ]),
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('nik')
                                                    ->label('NIK')
                                                    ->copyable()
                                                    ->copyMessage('NIK disalin!')
                                                    ->icon('heroicon-o-identification')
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
                                                TextEntry::make('phone')
                                                    ->label('No. Telepon')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon disalin!')
                                                    ->icon('heroicon-o-phone'),
                                            ]),
                                        TextEntry::make('address')
                                            ->label('Alamat Lengkap')
                                            ->columnSpanFull()
                                            ->markdown()
                                            ->prose(),
                                    ])
                                    ->collapsible(),

                                // Section::make('Foto Profil')
                                //   ->description('Foto profil anggota')
                                //   ->icon('heroicon-o-photo')
                                //   ->schema([
                                //     ImageEntry::make('profile_photo')
                                //       ->hiddenLabel()
                                //       ->imageHeight(200)
                                //       ->imageWidth(200)
                                //       ->circular()
                                //       ->placeholder('Tidak ada foto')
                                //       ->defaultImageUrl(fn($record) => match ($record->gender ?? null) {
                                //         'male' => asset('assets/images/img-man.jpeg'),
                                //         'female' => asset('assets/images/img-girl.jpeg'),
                                //         default => asset('assets/images/img-man.jpeg'),
                                //       }),
                                //   ])
                                //   ->collapsible(),

                                Section::make('Informasi Tambahan')
                                    ->description('Data pribadi lainnya')
                                    ->icon('heroicon-o-information-circle')
                                    ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('gender')
                                                    ->label('Jenis Kelamin')
                                                    ->badge()
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'male' => 'info',
                                                        'female' => 'danger',
                                                        default => 'gray',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'male' => 'Laki-laki',
                                                        'female' => 'Perempuan',
                                                        default => $state,
                                                    }),
                                            TextEntry::make('birth_place')
                                                    ->label('Tempat Lahir')
                                                    ->placeholder('Tidak diisi'),
                                        ]),
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('birth_date')
                                                    ->label('Tanggal Lahir')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days')
                                                    ->placeholder('Tidak diisi'),
                                            TextEntry::make('age')
                                                    ->label('Usia')
                                                    ->state(fn ($record) => $record->birth_date ? $record->birth_date->age.' tahun' : null)
                                                    ->placeholder('Tidak diisi'),
                                        ]),
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('occupation')
                                                    ->label('Pekerjaan')
                                                    ->placeholder('Tidak diisi')
                                                    ->badge()
                                                    ->color('warning')
                                                    ->formatStateUsing(fn ($state) => mb_strtoupper($state)),
                                            TextEntry::make('education')
                                                    ->label('Pendidikan')
                                                    ->placeholder('Tidak diisi')
                                                    ->badge()
                                                    ->color('success')
                                                    ->formatStateUsing(fn ($state) => mb_strtoupper($state)),
                                        ]),
                                    TextEntry::make('monthly_income')
                                        ->label('Penghasilan Bulanan')
                                        ->money('IDR', decimalPlaces: 0)
                                        ->icon('heroicon-o-banknotes')
                                        ->placeholder('Tidak diisi'),
                                ])
                                    ->collapsible(),
                            ]),

                        // Tab 2: Status Keanggotaan
                        Tab::make('Status Keanggotaan')
                            ->icon('heroicon-o-user-group')
                            ->schema([
                            Section::make('Status & Keanggotaan')
                                ->description('Informasi status keanggotaan')
                                ->icon('heroicon-o-shield-check')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('membership_status')
                                                    ->label('Status Keanggotaan')
                                                    ->badge()
                                                    ->icon(fn (string $state): string => match ($state) {
                                                        'active' => 'heroicon-o-check-circle',
                                                        'inactive' => 'heroicon-o-x-circle',
                                                        'suspended' => 'heroicon-o-exclamation-triangle',
                                                        'resigned' => 'heroicon-o-arrow-left-on-rectangle',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    })
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'active' => 'success',
                                                        'inactive' => 'gray',
                                                        'suspended' => 'danger',
                                                        'resigned' => 'warning',
                                                        default => 'gray',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'active' => 'Aktif',
                                                        'inactive' => 'Tidak Aktif',
                                                        'suspended' => 'Ditangguhkan',
                                                        'resigned' => 'Keluar',
                                                        default => $state,
                                                    }),
                                            TextEntry::make('cooperative.name')
                                                    ->label('Koperasi')
                                                    ->badge()
                                                    ->color('primary')
                                                    ->icon('heroicon-o-building-office-2'),
                                        ]),
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('join_date')
                                                    ->label('Tanggal Bergabung')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days'),
                                            TextEntry::make('resign_date')
                                                    ->label('Tanggal Keluar')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days')
                                                    ->placeholder('Masih aktif'),
                                        ]),
                                ])
                                ->collapsible(),

                            Section::make('Kontak Darurat')
                                ->description('Informasi kontak darurat')
                                ->icon('heroicon-o-phone')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('emergency_contact_name')
                                                    ->label('Nama Kontak Darurat')
                                                    ->placeholder('Tidak diisi'),
                                            TextEntry::make('emergency_contact_phone')
                                                    ->label('No. Telepon Darurat')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon darurat disalin!')
                                                    ->icon('heroicon-o-phone')
                                                    ->placeholder('Tidak diisi'),
                                        ]),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 3: Dokumen
                        Tab::make('Dokumen')
                            ->icon('heroicon-o-document')
                            ->schema([
                            Section::make('Dokumen Anggota')
                                ->description('Dokumen yang telah diupload')
                                ->icon('heroicon-o-folder')
                                ->schema([
                                    RepeatableEntry::make('memberDocuments')
                                        ->hiddenLabel()
                                        ->schema([
                                            TextEntry::make('document_type')
                                                    ->label('Jenis Dokumen')
                                                    ->badge()
                                                    ->color('info')
                                                    ->formatStateUsing(fn ($state) => match ($state) {
                                                        'ktp' => 'KTP',
                                                        'kk' => 'Kartu Keluarga',
                                                        'npwp' => 'NPWP',
                                                        'salary_slip' => 'Slip Gaji',
                                                        'selfie_photo' => 'Foto Selfie',
                                                        'other' => 'Lainnya',
                                                        default => ucwords(str_replace('_', ' ', $state)),
                                                    }),
                                            TextEntry::make('file_path')
                                                    ->label('File')
                                                    ->url(fn ($state) => MediaUrl::fromKey($state))
                                                    ->openUrlInNewTab()
                                                    ->icon('heroicon-o-arrow-top-right-on-square')
                                                    ->formatStateUsing(fn ($state) => $state ? ' Lihat file' : 'File tidak tersedia')
                                                    ->placeholder('File tidak tersedia'),
                                            TextEntry::make('created_at')
                                                    ->label('Diupload')
                                                    ->dateTime('d F Y H:i')
                                                    ->icon('heroicon-o-calendar-days'),
                                        ])
                                        ->columns(3),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 4: Rekening Bank
                        Tab::make('Rekening Bank')
                            ->icon('heroicon-o-banknotes')
                            ->schema([
                            Section::make('Rekening Bank')
                                ->description('Rekening bank yang terdaftar')
                                ->icon('heroicon-o-building-library')
                                ->schema([
                                    RepeatableEntry::make('memberBankAccounts')
                                        ->hiddenLabel()
                                        ->schema([
                                            TextEntry::make('bank_name')
                                                    ->label('Nama Bank')
                                                    ->badge(),
                                            TextEntry::make('account_number')
                                                    ->label('Nomor Rekening')
                                                    ->copyable()
                                                    ->copyMessage('Nomor rekening disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),
                                            TextEntry::make('account_holder_name')
                                                    ->label('Nama Pemegang')
                                                    ->weight('medium'),
                                            IconEntry::make('is_active')
                                                    ->label('Status')
                                                    ->boolean(),
                                            IconEntry::make('is_primary')
                                                    ->label('Rekening Utama')
                                                    ->boolean(),
                                            TextEntry::make('description')
                                                    ->label('Keterangan')
                                                    ->placeholder('Tidak ada keterangan')
                                                    ->columnSpanFull(),
                                        ])
                                        ->columns(3),
                                ])
                                ->collapsible(),
                        ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
