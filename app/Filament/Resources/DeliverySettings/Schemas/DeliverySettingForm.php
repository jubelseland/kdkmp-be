<?php

namespace App\Filament\Resources\DeliverySettings\Schemas;

use App\Models\DeliverySetting;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class DeliverySettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Ongkos kirim aktif')
                            ->default(true)
                            ->helperText('Jika dimatikan, ongkos kirim pesanan online dihitung Rp0.'),
                    ]),

                Section::make('Tarif jarak')
                    ->description('Dihitung dari jarak toko ke alamat pengiriman.')
                    ->schema([
                        TextInput::make('price_per_km')
                            ->label('Harga per kilometer')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->minValue(0)
                            ->maxValue(99_999_999),

                        TextInput::make('minimum_distance_km')
                            ->label('Jarak minimal')
                            ->suffix('km')
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->minValue(0)
                            ->maxValue(999.99)
                            ->step(0.1)
                            ->helperText('Jarak di bawah ini dikenai biaya minimal.'),

                        TextInput::make('minimum_fee')
                            ->label('Biaya minimal')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->minValue(0)
                            ->maxValue(99_999_999),
                    ])
                    ->columns(['default' => 1, 'md' => 3]),

                Section::make('Tambahan berat')
                    ->description('Biaya tambahan sekali kirim bila pesanan melebihi batas berat.')
                    ->schema([
                        TextInput::make('weight_threshold_kg')
                            ->label('Batas berat')
                            ->suffix('kg')
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->minValue(0)
                            ->maxValue(999.99)
                            ->step(0.1),

                        TextInput::make('additional_fee')
                            ->label('Biaya tambahan')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->default(0)
                            ->required()
                            ->minValue(0)
                            ->maxValue(99_999_999),
                    ])
                    ->columns(['default' => 1, 'md' => 2]),

                Section::make('Kurir')
                    ->schema([
                        TextInput::make('courier_share_percentage')
                            ->label('Bagian kurir')
                            ->suffix('%')
                            ->numeric()
                            ->default(100)
                            ->required()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(1)
                            ->helperText('Sisanya menjadi bagian koperasi. Contoh: 80 berarti kurir 80%, koperasi 20%.'),

                        Toggle::make('auto_assign_enabled')
                            ->label('Pilih kurir otomatis')
                            ->default(true)
                            ->live()
                            ->helperText('Kurir dipilih sistem saat pesanan siap dikirim.'),

                        Select::make('auto_assign_mode')
                            ->label('Cara pemilihan')
                            ->options([
                                DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN => 'Bergiliran (pesanan dibagi rata)',
                            ])
                            ->default(DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN)
                            ->required()
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => (bool) $get('auto_assign_enabled')),
                    ]),
            ])
            ->columns(1);
    }
}
