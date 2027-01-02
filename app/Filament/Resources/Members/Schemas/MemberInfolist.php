<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Enums\Education;
use App\Enums\Occupation;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Support\MemberProfile;
use App\Models\Member;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Isi tab Data Anggota di halaman Lihat. Banner identitas dan kolom kanan (kartu anggota, simpanan,
 * pinjaman) memakai tampilan kustom ({@see MemberProfile}); Informasi Pribadi serta Alamat dan Kontak
 * Darurat memakai Section infolist bawaan Filament. Dokumen, rekening bank, dan alamat pengiriman
 * punya tab sendiri.
 */
class MemberInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Group::make([
                    View::make('filament.members.member-header'),

                    Section::make('Informasi Pribadi')
                        ->description('Identitas dan kontak anggota')
                        ->icon(Heroicon::OutlinedIdentification)
                        ->headerActions([
                            Action::make('editProfile')
                                ->label('Ubah')
                                ->icon(Heroicon::OutlinedPencilSquare)
                                ->color('gray')
                                ->size('sm')
                                ->url(fn (Member $record): string => MemberResource::getUrl('edit', ['record' => $record]))
                                ->visible(fn (Member $record): bool => MemberResource::canEdit($record)),
                        ])
                        ->columns(2)
                        ->schema([
                            TextEntry::make('nik')
                                ->label('NIK')
                                ->icon(Heroicon::OutlinedIdentification)
                                ->formatStateUsing(fn (?string $state): ?string => MemberProfile::maskNik($state))
                                ->copyable()
                                ->copyMessage('NIK disalin!')
                                ->placeholder('-'),
                            TextEntry::make('gender')
                                ->label('Jenis Kelamin')
                                ->formatStateUsing(fn (?string $state): string => match ($state) {
                                    'male' => 'Laki-laki',
                                    'female' => 'Perempuan',
                                    default => (string) $state,
                                })
                                ->placeholder('-'),
                            TextEntry::make('user.email')
                                ->label('E-mail')
                                ->icon(Heroicon::OutlinedEnvelope)
                                ->placeholder('-'),
                            TextEntry::make('phone')
                                ->label('No. Telepon')
                                ->icon(Heroicon::OutlinedPhone)
                                ->copyable()
                                ->copyMessage('Nomor telepon disalin!')
                                ->placeholder('-'),
                            TextEntry::make('birth_place')
                                ->label('Tempat Lahir')
                                ->placeholder('-'),
                            TextEntry::make('birth_date')
                                ->label('Tanggal Lahir')
                                ->icon(Heroicon::OutlinedCalendarDays)
                                ->date('d F Y')
                                ->placeholder('-'),
                            TextEntry::make('occupation')
                                ->label('Pekerjaan')
                                ->formatStateUsing(fn (?string $state): string => (string) Occupation::labelFor($state))
                                ->placeholder('-'),
                            TextEntry::make('education')
                                ->label('Pendidikan')
                                ->formatStateUsing(fn (?string $state): string => (string) Education::labelFor($state))
                                ->placeholder('-'),
                            TextEntry::make('monthly_income')
                                ->label('Penghasilan Bulanan')
                                ->icon(Heroicon::OutlinedBanknotes)
                                ->money('IDR', decimalPlaces: 0)
                                ->placeholder('-'),
                            TextEntry::make('resign_date')
                                ->label('Tanggal Keluar')
                                ->date('d F Y')
                                ->visible(fn (Member $record): bool => $record->resign_date !== null && $record->membership_status !== 'inactive'),
                            TextEntry::make('rejection_reason')
                                ->label('Alasan Penolakan')
                                ->columnSpanFull()
                                ->visible(fn (Member $record): bool => filled($record->rejection_reason)),
                        ]),

                    MemberEmploymentFields::infolistSection(),

                    Section::make('Alamat & Kontak Darurat')
                        ->description('Domisili anggota dan orang yang bisa dihubungi')
                        ->icon(Heroicon::OutlinedHome)
                        ->columns(2)
                        ->schema([
                            TextEntry::make('address')
                                ->label('Alamat Lengkap')
                                ->placeholder('-')
                                ->columnSpanFull(),
                            TextEntry::make('emergency_contact_name')
                                ->label('Nama Kontak Darurat')
                                ->placeholder('-'),
                            TextEntry::make('emergency_contact_phone')
                                ->label('Telepon Kontak Darurat')
                                ->icon(Heroicon::OutlinedPhone)
                                ->copyable()
                                ->copyMessage('Nomor telepon disalin!')
                                ->placeholder('-'),
                            TextEntry::make('login_access')
                                ->label('Akses Login')
                                ->icon(Heroicon::OutlinedKey)
                                ->state(fn (Member $record): string => filled($record->user_id)
                                    ? 'Punya akun login ('.($record->user?->email ?? '-').')'
                                    : 'Tidak punya akun login')
                                ->columnSpanFull(),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 2]),

                Group::make([
                    View::make('filament.members.member-aside'),
                ])->columnSpan(1),
            ]);
    }
}
