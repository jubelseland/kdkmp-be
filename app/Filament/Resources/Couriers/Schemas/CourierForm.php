<?php

namespace App\Filament\Resources\Couriers\Schemas;

use App\Services\CourierAdminCreateService;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CourierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Kurir')
                    ->columns(2)
                    ->icon('heroicon-o-user')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Kurir')
                            ->placeholder('Nama Kurir')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('nik')
                            ->label('NIK')
                            ->placeholder('3201234567890123')
                            ->required()
                            ->maxLength(20)
                            ->rule(function ($get, $record) {
                                $cooperativeId = $get('cooperative_id')
                                    ?? Filament::getTenant()?->id
                                    ?? Auth::user()?->cooperative_id
                                    ?? $record?->cooperative_id;

                                // Aktif saja; soft-deleted NIK di-restore di CourierAdminCreateService.
                                $rule = Rule::unique('couriers', 'nik')
                                    ->whereNull('deleted_at')
                                    ->ignore($record?->id);

                                if ($cooperativeId) {
                                    $rule->where('cooperative_id', $cooperativeId);
                                }

                                return $rule;
                            }),
                        TextInput::make('phone')
                            ->label('Nomor Telepon')
                            ->placeholder('081234567890')
                            ->required()
                            ->maxLength(20),
                        Select::make('vehicle_type')
                            ->label('Jenis Kendaraan')
                            ->placeholder('Pilih Jenis Kendaraan')
                            ->required()
                            ->options([
                                'motorcycle' => 'Motor',
                                'bicycle' => 'Sepeda',
                                'car' => 'Mobil',
                            ])
                            ->native(false),
                        TextInput::make('vehicle_number')
                            ->label('Nomor Kendaraan')
                            ->placeholder('Contoh: B 1234 ABC')
                            ->maxLength(20),
                        TextInput::make('vehicle_brand')
                            ->label('Merk Kendaraan')
                            ->placeholder('Contoh: Honda, Yamaha, Toyota')
                            ->maxLength(100),
                        TextInput::make('vehicle_year')
                            ->label('Tahun Pembuatan')
                            ->placeholder('Contoh: 2020')
                            ->numeric()
                            ->minValue(1900)
                            ->maxValue(now()->year)
                            ->helperText('Tahun pembuatan kendaraan'),
                    ])->collapsible(),

                Section::make('Akun Login Kurir')
                    ->description(fn ($context, $record) => $context === 'edit' && $record?->user_id
                        ? 'Akun kurir sudah terhubung. Data akun tidak dapat diubah dari sini.'
                        : 'Kosongkan jika tidak ingin membuat akun login untuk kurir. Akun ini digunakan untuk akses aplikasi mobile kurir.')
                    ->columns(2)
                    ->icon('heroicon-o-key')
                    ->schema([
                        Select::make('user.link_user_id')
                            ->label('Tautkan akun yang sudah ada')
                            ->options(fn ($get, $record): array => app(CourierAdminCreateService::class)->linkableUserOptions(
                                (int) ($record?->cooperative_id ?? Filament::getTenant()?->id ?? $get('cooperative_id') ?? Auth::user()?->cooperative_id),
                            ))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->visible(fn ($record): bool => blank($record?->user_id))
                            ->helperText('Untuk anggota atau pengurus yang sudah punya akun. Kosongkan bila ingin membuat akun baru.')
                            ->columnSpanFull(),
                        TextInput::make('user.name')
                            ->label('Nama Pengguna')
                            ->visible(fn ($get): bool => blank($get('user.link_user_id')))
                            ->placeholder('Contoh: Budi Santoso')
                            ->maxLength(255)
                            ->required(fn ($get) => ! empty($get('user.email')) || ! empty($get('user.password')))
                            ->readOnly(fn ($context, $record) => $context === 'edit' && $record?->user_id),
                        TextInput::make('user.email')
                            ->label('Email')
                            ->visible(fn ($get): bool => blank($get('user.link_user_id')))
                            ->placeholder('Contoh: budi.santoso@example.com')
                            ->email()
                            ->maxLength(255)
                            ->required(fn ($get) => ! empty($get('user.name')) || ! empty($get('user.password')))
                            ->readOnly(fn ($context, $record) => $context === 'edit' && $record?->user_id)
                            ->rules(fn ($context, $record) => [
                                'nullable',
                                'email',
                                // Aktif saja; soft-deleted email di-restore di CreateCourier.
                                Rule::unique('users', 'email')
                                    ->whereNull('deleted_at')
                                    ->ignore($context === 'edit' && $record?->user?->id ? $record->user->id : null),
                            ]),
                        TextInput::make('user.password')
                            ->label('Kata Sandi')
                            ->visible(fn ($get): bool => blank($get('user.link_user_id')))
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->minLength(8)
                            ->hiddenOn('edit')
                            ->autocomplete('new-password')
                            ->required(fn ($get) => ! empty($get('user.name')) || ! empty($get('user.email')))
                            ->dehydrated(fn ($state) => filled($state))
                            ->helperText('Minimal 8 karakter.'),
                    ])->collapsible(),

                Section::make('Dokumen Mitra Kurir')
                    ->columns(2)
                    ->icon('heroicon-o-clipboard-document')
                    ->schema([
                        FileUpload::make('photo')
                            ->label('Foto Kurir')
                            ->image()
                            ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
                            ->directory('couriers/photos')
                            ->imageEditor()
                            ->disk('s3-proxy')
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->maxSize(2048)
                            ->required()
                            ->imagePreviewHeight('150')
                            ->helperText('Unggah foto profil kurir (maksimal 2MB).'),
                        FileUpload::make('ktp')
                            ->label('Foto KTP')
                            ->directory('couriers/ktp')
                            ->acceptedFileTypes(UploadHelper::IMAGE_AND_PDF_TYPES)
                            ->disk('s3-proxy')
                            ->visibility('private')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->maxSize(4096)
                            ->required()
                            ->helperText('Simpan berkas KTP sebagai bukti identitas.'),
                    ])->collapsible(),
            ])->columns(1);
    }
}
