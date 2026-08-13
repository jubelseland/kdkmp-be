<?php

namespace App\Filament\Resources\DeliverySettings\Schemas;

use App\Models\DeliverySetting;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DeliverySettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pengaturan Tarif Ongkir')
                    ->description('Atur tarif pengiriman berdasarkan jarak dan berat produk')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->schema([
                        Section::make('Tarif Berdasarkan Jarak')
                            ->description('Pengaturan tarif berdasarkan jarak dari toko ke alamat pengiriman')
                            ->schema([
                                TextInput::make('price_per_km')
                                    ->label('Harga per Kilometer')
                                    ->prefix('Rp')
                                    ->suffix('per km')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->minValue(0)
                                    ->helperText('Tarif yang dikenakan per kilometer jarak pengiriman')
                                    ->columnSpan(1),

                                TextInput::make('minimum_distance_km')
                                    ->label('Jarak Minimal')
                                    ->suffix('km')
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->minValue(0)
                                    ->step(0.1)
                                    ->helperText('Jarak minimal untuk menerapkan biaya minimal (contoh: 4 km)')
                                    ->columnSpan(1),

                                TextInput::make('minimum_fee')
                                    ->label('Biaya Minimal')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->minValue(0)
                                    ->helperText('Biaya minimal yang dikenakan jika jarak < jarak minimal (contoh: Rp 2.000)')
                                    ->columnSpan(1),
                            ])
                            ->columns(3),

                        Section::make('Charge Tambahan Berat')
                            ->description('Pengaturan charge tambahan jika berat produk melebihi threshold')
                            ->schema([
                                TextInput::make('weight_threshold_kg')
                                    ->label('Threshold Berat')
                                    ->suffix('kg')
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->minValue(0)
                                    ->step(0.1)
                                    ->helperText('Berat minimal untuk dikenakan charge tambahan (contoh: 5 kg)')
                                    ->columnSpan(1),

                                TextInput::make('additional_fee')
                                    ->label('Charge Tambahan')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->minValue(0)
                                    ->helperText('Charge tambahan jika berat produk > threshold (contoh: Rp 5.000)')
                                    ->columnSpan(1),
                            ])
                            ->columns(2),

                        Section::make('Pembagian Profit Sharing')
                            ->description('Atur pembagian ongkir antara koperasi dan kurir')
                            ->schema([
                                TextInput::make('courier_share_percentage')
                                    ->label('Persentase untuk Kurir')
                                    ->suffix('%')
                                    ->numeric()
                                    ->default(100.00)
                                    ->required()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(1)
                                    ->helperText('Persentase ongkir yang akan diterima kurir (0-100). Sisanya untuk koperasi. Contoh: 80 berarti kurir 80%, koperasi 20%')
                                    ->columnSpan(1),
                            ])
                            ->columns(1),

                        Section::make('Auto Assign Driver')
                            ->description('Atur assignment driver otomatis saat pesanan siap dikirim')
                            ->schema([
                                Toggle::make('auto_assign_enabled')
                                    ->label('Aktifkan Auto Assign Driver')
                                    ->default(true)
                                    ->helperText('Jika aktif, sistem akan otomatis memilih driver berdasarkan mode yang dipilih.'),

                                Select::make('auto_assign_mode')
                                    ->label('Mode Auto Assign')
                                    ->options([
                                        DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN => 'Round Robin (Pemerataan order)',
                                    ])
                                    ->default(DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN)
                                    ->required()
                                    ->visible(fn ($get): bool => (bool) $get('auto_assign_enabled'))
                                    ->helperText('Mode saat ini menggunakan pemerataan order antar driver aktif dan available.'),
                            ])
                            ->columns(1),
                    ]),
            ])->columns(1);
    }
}
