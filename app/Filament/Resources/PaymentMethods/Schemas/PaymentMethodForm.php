<?php

namespace App\Filament\Resources\PaymentMethods\Schemas;

use App\Enums\PaymentMode;
use App\Enums\SavingBalanceScope;
use App\Rules\SecureImageUpload;
use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PaymentMethodForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('payment_mode')
                            ->label('Mode Pembayaran')
                            ->options(PaymentMode::class)
                            ->default(PaymentMode::Manual)
                            ->required()
                            ->live()
                            // Tanpa gateway hanya ada mode manual, jadi pilihannya disembunyikan.
                            ->visible(fn (): bool => config('services.btn.va_enabled'))
                            ->dehydratedWhenHidden()
                            ->helperText('Manual: konfirmasi admin. Otomatis: settlement via payment gateway (mis. VA BTN).'),

                        Select::make('type')
                            ->label('Jenis Metode Pembayaran')
                            ->searchable()
                            ->options(fn (Get $get): array => self::isAutomaticMode($get('payment_mode')) ? [
                                'virtual_account' => 'Virtual Account',
                            ] : [
                                'cash' => 'Cash',
                                'bank_transfer' => 'Bank Transfer',
                                'qris' => 'QRIS',
                                'ewallet' => 'E-Wallet',
                                'member_credit' => 'Kredit anggota (bayar belakangan)',
                                'saving_balance' => 'Saldo simpanan anggota',
                                'other' => 'Lainnya',
                            ])
                            ->helperText(fn (Get $get): ?string => match ($get('type')) {
                                'member_credit' => 'Hanya muncul di kasir untuk anggota aktif yang punya limit kredit. Tidak tersedia di aplikasi anggota dan kasir offline.',
                                'saving_balance' => 'Membayar dengan saldo simpanan anggota. Pemakaian saldo belum aktif di transaksi; saat ini hanya pengaturan cakupannya. Simpanan wajib tidak pernah bisa dipakai.',
                                default => null,
                            })
                            ->required()
                            ->live(),

                        Select::make('saving_balance_scope')
                            ->label('Simpanan yang Boleh Dipakai')
                            ->options(SavingBalanceScope::class)
                            ->default(SavingBalanceScope::Voluntary)
                            ->required(fn (Get $get): bool => $get('type') === 'saving_balance')
                            ->visible(fn (Get $get): bool => $get('type') === 'saving_balance')
                            ->helperText('Sukarela: hanya jenis simpanan bernama sukarela. Semua yang boleh ditarik: jenis simpanan tidak wajib yang bisa ditarik. Jenis wajib (pokok/wajib) tidak pernah ikut.'),

                        TextInput::make('name')
                            ->label('Nama Metode Pembayaran')
                            ->placeholder(fn (): string => config('services.btn.va_enabled')
                                ? 'Contoh: Transfer BCA / VA BTN / QRIS'
                                : 'Contoh: Transfer BCA / QRIS')
                            ->required()
                            ->maxLength(255),

                        Group::make()
                            ->statePath('account_details')
                            ->schema([
                                Select::make('provider')
                                    ->label('Provider')
                                    ->options([
                                        'btn' => 'BTN',
                                    ])
                                    ->required(fn (Get $get): bool => self::isAutomaticVaFromNested($get))
                                    ->visible(fn (Get $get): bool => self::isAutomaticVaFromNested($get)),
                                Select::make('channel')
                                    ->label('Channel')
                                    ->options([
                                        'virtual_account' => 'Virtual Account',
                                    ])
                                    ->required(fn (Get $get): bool => self::isAutomaticVaFromNested($get))
                                    ->visible(fn (Get $get): bool => self::isAutomaticVaFromNested($get)),
                                TextInput::make('settlement_account_number')
                                    ->label('Nomor Rekening Settlement (currentAccountNo)')
                                    ->placeholder('Nomor rekening giro koperasi di BTN')
                                    ->required(fn (Get $get): bool => self::isAutomaticVaFromNested($get))
                                    ->maxLength(50)
                                    ->visible(fn (Get $get): bool => self::isAutomaticVaFromNested($get)),
                                TextInput::make('settlement_account_holder')
                                    ->label('Nama Pemilik Rekening Settlement')
                                    ->placeholder('Nama koperasi sesuai rekening')
                                    ->maxLength(100)
                                    ->visible(fn (Get $get): bool => self::isAutomaticVaFromNested($get)),

                                TextInput::make('bank_name')
                                    ->label('Nama Bank')
                                    ->placeholder('Contoh: BCA')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'bank_transfer')),
                                TextInput::make('account_number')
                                    ->label('Nomor Rekening')
                                    ->placeholder('Contoh: 1234567890')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'bank_transfer')),
                                TextInput::make('account_holder')
                                    ->label('Nama Pemilik Rekening')
                                    ->placeholder('Contoh: Jonter Simanjuntak')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'bank_transfer')),

                                TextInput::make('merchant_id')
                                    ->label('Merchant ID')
                                    ->placeholder('Contoh: 1234567890')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'qris')),
                                TextInput::make('merchant_name')
                                    ->label('Nama Merchant')
                                    ->placeholder('Contoh: Koperasi Desa Sukamaju')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'qris')),
                                FileUpload::make('qr_image')
                                    ->label('Gambar QRIS')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                                    ->rules([new SecureImageUpload])
                                    ->validationMessages([
                                        'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                                    ])
                                    ->directory('qris')
                                    ->disk('s3-proxy')
                                    ->visibility('public')
                                    ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'qris')),

                                TextInput::make('phone_number')
                                    ->label('Nomor E-Wallet')
                                    ->placeholder('Contoh: 081234567890')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'ewallet')),
                                TextInput::make('account_name')
                                    ->label('Nama Akun E-Wallet')
                                    ->placeholder('Contoh: Bendahara Koperasi')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'ewallet')),

                                TextInput::make('info')
                                    ->label('Detail Tambahan')
                                    ->placeholder('Informasi metode pembayaran lainnya')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => self::isManualTypeFromNested($get, 'other')),
                            ])
                            ->visible(fn (Get $get): bool => filled($get('type')) && $get('type') !== 'cash')
                            ->columnSpanFull(),

                        FileUpload::make('icon')
                            ->label('Logo Metode Pembayaran')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                            ->rules([new SecureImageUpload])
                            ->validationMessages([
                                'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                            ])
                            ->directory('payment_methods')
                            ->disk('s3-proxy')
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->columnSpanFull(),

                        Toggle::make('requires_proof')
                            ->label('Perlu Bukti Pembayaran')
                            ->required()
                            ->default(false)
                            ->disabled(fn (Get $get): bool => self::isAutomaticMode($get('payment_mode')))
                            ->dehydrated()
                            ->helperText(fn (Get $get): ?string => self::isAutomaticMode($get('payment_mode'))
                                ? 'Metode otomatis tidak memerlukan bukti transfer.'
                                : null),

                        Select::make('allowed_transaction_types')
                            ->label('Jenis Transaksi yang Diizinkan')
                            ->placeholder('Pilih jenis transaksi yang dapat menggunakan metode pembayaran ini')
                            ->multiple()
                            ->searchable()
                            ->options([
                                'simpanan' => 'Simpanan',
                                'pinjaman' => 'Pinjaman',
                                'pos' => 'POS',
                                'marketplace' => 'Marketplace',
                                'tabungan_haji' => 'Tabungan Haji',
                                'tabungan_umrah' => 'Tabungan Umrah',
                                'tabungan_kurban' => 'Tabungan Kurban',
                            ])
                            ->helperText('Pilih satu atau lebih jenis transaksi. Kosongkan jika dapat digunakan untuk semua jenis transaksi.'),
                    ]),
            ])->columns(1);
    }

    private static function isAutomaticMode(mixed $mode): bool
    {
        if ($mode instanceof PaymentMode) {
            return $mode === PaymentMode::Automatic;
        }

        return $mode === PaymentMode::Automatic->value;
    }

    private static function isAutomaticVaFromNested(Get $get): bool
    {
        return self::isAutomaticMode($get('../payment_mode'))
            && $get('../type') === 'virtual_account';
    }

    private static function isManualTypeFromNested(Get $get, string $type): bool
    {
        return ! self::isAutomaticMode($get('../payment_mode'))
            && $get('../type') === $type;
    }
}
