<?php

namespace App\Filament\Resources\Cooperatives\Schemas;

use App\Enums\CooperativeType;
use App\Support\MediaUrl;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class CooperativeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Koperasi')
                    ->description('Data utama koperasi')
                    ->icon('heroicon-o-building-office-2')
                    ->schema([
                        ImageEntry::make('logo_url')
                            ->defaultImageUrl(fn ($record) => match ($record->type ?? null) {
                                CooperativeType::Umum => url('/assets/logos/logo-koperasi.png'),
                                default => url('/assets/logos/logo-kdkmp.png'),
                            }),
                        TextEntry::make('name')
                            ->label('Nama Koperasi')
                            ->size('lg')
                            ->weight('bold')
                            ->color('primary'),
                        TextEntry::make('nik')
                            ->label('NIK')
                            ->copyable()
                            ->copyMessage('NIK disalin!')
                            ->icon('heroicon-o-identification')
                            ->placeholder('Belum diisi'),
                        TextEntry::make('simkopdes_partnership_verified_at')
                            ->label('Partnership SIMKOPDES')
                            ->badge()
                            ->formatStateUsing(function (mixed $state): string {
                                if (! $state) {
                                    return 'Belum terverifikasi';
                                }

                                $verifiedAt = $state instanceof CarbonInterface
                                    ? $state
                                    : Carbon::parse((string) $state);

                                return 'Terverifikasi — '.$verifiedAt->format('d M Y H:i');
                            })
                            ->color(fn (mixed $state): string => $state ? 'success' : 'gray')
                            ->icon(fn (mixed $state): string => $state ? 'heroicon-o-check-badge' : 'heroicon-o-clock')
                            ->visible(fn (): bool => (bool) config('simkopdes.enabled')),
                        TextEntry::make('legal_number')
                            ->label('Nomor Badan Hukum')
                            ->copyable()
                            ->copyMessage('Nomor badan hukum disalin!')
                            ->icon('heroicon-o-clipboard-document')
                            ->placeholder('Belum diisi'),
                        TextEntry::make('address')
                            ->label('Alamat Lengkap')
                            ->columnSpanFull()
                            ->markdown()
                            ->placeholder('Belum diisi')
                            ->prose(),
                        Grid::make(3)
                            ->schema([
                                TextEntry::make('rt')
                                    ->label('RT')
                                    ->placeholder('-'),
                                TextEntry::make('rw')
                                    ->label('RW')
                                    ->placeholder('-'),
                                TextEntry::make('postal_code')
                                    ->label('Kode Pos')
                                    ->placeholder('-'),
                            ]),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),

                Section::make('Lokasi')
                    ->description('Informasi geografis koperasi')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('village.district.regency.province.name')
                                    ->label('Provinsi')
                                    ->badge()
                                    ->color('success')
                                    ->placeholder('Tidak dipetakan'),
                                TextEntry::make('village.district.regency.name')
                                    ->label('Kabupaten/Kota')
                                    ->badge()
                                    ->color('info')
                                    ->placeholder('Tidak dipetakan'),
                                TextEntry::make('village.district.name')
                                    ->label('Kecamatan')
                                    ->badge()
                                    ->color('warning')
                                    ->placeholder('Tidak dipetakan'),
                                TextEntry::make('village.name')
                                    ->label('Desa/Kelurahan')
                                    ->badge()
                                    ->color('primary')
                                    ->placeholder('Tidak dipetakan'),
                            ]),
                    ])
                    ->collapsible(),

                Section::make('Kontak & Status')
                    ->description('Informasi kontak dan status operasional')
                    ->icon('heroicon-o-phone')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('phone')
                                    ->label('Nomor Telepon')
                                    ->icon('heroicon-o-phone')
                                    ->copyable()
                                    ->copyMessage('Nomor telepon disalin!')
                                    ->placeholder('Belum diisi'),
                                TextEntry::make('email')
                                    ->label('Email')
                                    ->icon('heroicon-o-envelope')
                                    ->copyable()
                                    ->copyMessage('Email disalin!')
                                    ->url(fn ($record) => "mailto:{$record->email}")
                                    ->placeholder('Belum diisi'),
                            ]),
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('established_date')
                                    ->label('Tanggal Berdiri')
                                    ->date('d F Y')
                                    ->icon('heroicon-o-calendar-days')
                                    ->placeholder('Belum diisi'),
                                TextEntry::make('status')
                                    ->label('Status')
                                    ->badge()
                                    ->color(fn (string $state): string => match ($state) {
                                        'active' => 'success',
                                        'inactive' => 'gray',
                                        'suspended' => 'danger',
                                    })
                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                        'active' => 'Aktif',
                                        'inactive' => 'Tidak Aktif',
                                        'suspended' => 'Ditangguhkan',
                                    }),
                            ]),
                    ])
                    ->collapsible(),

                Section::make('Dokumen AD & ART')
                    ->description('Anggaran Dasar dan Anggaran Rumah Tangga')
                    ->icon('heroicon-o-document-text')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('ad_file')
                                    ->label('File AD (Anggaran Dasar)')
                                    ->formatStateUsing(fn ($state) => $state ? 'File tersedia' : 'Belum ada file')
                                    ->badge()
                                    ->color(fn ($state) => $state ? 'success' : 'gray')
                                    ->icon(fn ($state) => $state ? 'heroicon-o-document-check' : 'heroicon-o-document-minus')
                                    ->url(fn ($record) => MediaUrl::fromKey($record->ad_file))
                                    ->openUrlInNewTab()
                                    ->helperText(fn ($record) => $record->ad_file ? 'Klik untuk membuka file AD' : null),
                                TextEntry::make('art_file')
                                    ->label('File ART (Anggaran Rumah Tangga)')
                                    ->formatStateUsing(fn ($state) => $state ? 'File tersedia' : 'Belum ada file')
                                    ->badge()
                                    ->color(fn ($state) => $state ? 'success' : 'gray')
                                    ->icon(fn ($state) => $state ? 'heroicon-o-document-check' : 'heroicon-o-document-minus')
                                    ->url(fn ($record) => MediaUrl::fromKey($record->art_file))
                                    ->openUrlInNewTab()
                                    ->helperText(fn ($record) => $record->art_file ? 'Klik untuk membuka file ART' : null),
                            ]),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
