<?php

namespace App\Filament\Resources\PaymentMethods\Schemas;

use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Group;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;

class PaymentMethodForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('type')
                            ->label('Jenis Metode Pembayaran')
                            ->searchable()
                            ->options([
                                'cash' => 'Cash',
                                'bank_transfer' => 'Bank Transfer',
                                'qris' => 'QRIS',
                                'ewallet' => 'E-Wallet',
                                'other' => 'Lainnya',
                            ])
                            ->required()
                            ->live()
                            ->afterStateHydrated(function ($set, $record) {
                                if ($record && $record->type) {
                                    $set('type', $record->type);
                                }
                            }),
                        TextInput::make('name')
                            ->label('Nama Metode Pembayaran')
                            ->placeholder('Contoh: Transfer BCA / QRIS / E-Wallet')
                            ->required()
                            ->maxLength(255),

                        // ACCOUNT DETAILS: BANK TRANSFER
                        Group::make()
                            ->visible(fn($get) => $get('type') === 'bank_transfer')
                            ->statePath('account_details')
                            ->schema([
                                TextInput::make('bank_name')
                                    ->label('Nama Bank')
                                    ->placeholder('Contoh: BCA')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('bank_name', $record->account_details['bank_name'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                                TextInput::make('account_number')
                                    ->label('Nomor Rekening')
                                    ->placeholder('Contoh: 1234567890')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('account_number', $record->account_details['account_number'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                                TextInput::make('account_holder')
                                    ->label('Nama Pemilik Rekening')
                                    ->placeholder('Contoh: Jonter Simanjuntak')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('account_holder', $record->account_details['account_holder'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),

                        // ACCOUNT DETAILS: QRIS
                        Group::make()
                            ->visible(fn($get) => $get('type') === 'qris')
                            ->statePath('account_details')
                            ->schema([
                                TextInput::make('merchant_id')
                                    ->label('Merchant ID')
                                    ->placeholder('Contoh: 1234567890')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('merchant_id', $record->account_details['merchant_id'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                                TextInput::make('merchant_name')
                                    ->label('Nama Merchant')
                                    ->placeholder('Contoh: Koperasi Desa Sukamaju')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('merchant_name', $record->account_details['merchant_name'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                                FileUpload::make('qr_image')
                                    ->label('Gambar QRIS')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                                    ->rules([new \App\Rules\SecureImageUpload()])
                                    ->validationMessages([
                                        'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                                    ])
                                    ->directory('qris')
                                    ->disk('s3-proxy')
                                    ->visibility('public')
                                    ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),

                        // ACCOUNT DETAILS: E-WALLET
                        Group::make()
                            ->visible(fn($get) => $get('type') === 'ewallet')
                            ->statePath('account_details')
                            ->schema([
                                TextInput::make('phone_number')
                                    ->label('Nomor E-Wallet')
                                    ->placeholder('Contoh: 081234567890')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('phone_number', $record->account_details['phone_number'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                                TextInput::make('account_name')
                                    ->label('Nama Akun E-Wallet')
                                    ->placeholder('Contoh: Bendahara Koperasi')
                                    ->afterStateHydrated(function ($set, $record) {
                                        if ($record && is_array($record->account_details ?? null)) {
                                            $set('account_name', $record->account_details['account_name'] ?? null);
                                        }
                                    })
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),

                        // OTHER TYPE: free-form key/value
                        KeyValue::make('account_details')
                            ->label('Detail Akun Metode Pembayaran (Lainnya)')
                            ->addActionLabel('Tambah Detail Akun')
                            ->keyPlaceholder('Kunci (mis. info)')
                            ->valuePlaceholder('Nilai')
                            ->reorderable()
                            ->visible(fn($get) => $get('type') === 'other')
                            ->columnSpanFull(),


                        FileUpload::make('icon')
                            ->label('Logo Metode Pembayaran')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                            ->rules([new \App\Rules\SecureImageUpload()])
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
                            ->default(false),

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
                            ->helperText('Pilih satu atau lebih jenis transaksi yang dapat menggunakan metode pembayaran ini. Kosongkan jika dapat digunakan untuk semua jenis transaksi.'),
                    ])
            ])->columns(1);
    }
}
