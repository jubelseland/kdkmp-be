<?php

namespace App\Filament\Resources\Stores\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class StoreForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Toko')
                    ->tabs([
                        // Tab 1: Informasi Dasar
                        Tab::make('Informasi Dasar')
                            ->icon(Heroicon::BuildingStorefront)
                            ->schema([
                                Section::make('Data Toko')
                                    ->description('Informasi dasar toko dan pengaturan')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('name')
                                                    ->label('Nama Toko')
                                                    ->placeholder('Contoh: Toko ABC')
                                                    ->required()
                                                    ->maxLength(255),

                                                TextInput::make('phone')
                                                    ->label('Nomor Telepon')
                                                    ->tel()
                                                    ->telRegex('/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/')
                                                    ->maxLength(20)
                                                    ->placeholder('08xxxxxxxxxx'),
                                            ]),

                                        Grid::make(2)
                                            ->schema([
                                                ToggleButtons::make('store_type')
                                                    ->label('Tipe Toko')
                                                    ->options([
                                                        'grocery' => 'Sembako',
                                                        'pharmacy' => 'Apotek',
                                                        'general' => 'General Store',
                                                    ])
                                                    ->colors([
                                                        'grocery' => 'primary',
                                                        'pharmacy' => 'info',
                                                        'general' => 'gray',
                                                    ])
                                                    ->icons([
                                                        'grocery' => 'heroicon-o-shopping-bag',
                                                        'pharmacy' => 'heroicon-o-beaker',
                                                        'general' => 'heroicon-o-building-storefront',
                                                    ])
                                                    ->inline()
                                                    ->default('grocery')
                                                    ->required(),

                                                TextInput::make('display_order')
                                                    ->label('Urutan Tampil')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->helperText('Angka untuk mengurutkan toko (0 = paling atas)'),
                                            ]),

                                        Textarea::make('description')
                                            ->label('Deskripsi Toko')
                                            ->rows(3)
                                            ->columnSpanFull()
                                            ->placeholder('Deskripsikan toko Anda secara singkat...'),
                                        Grid::make(2)
                                            ->schema([
                                                Toggle::make('is_active')
                                                    ->label('Status Aktif')
                                                    ->helperText('Aktifkan atau nonaktifkan toko')
                                                    ->default(true),

                                                Toggle::make('is_official')
                                                    ->label('Toko Official POS')
                                                    ->helperText('Tandai sebagai toko official untuk sistem kasir dan inventory.')
                                                    ->default(false)
                                                    ->reactive(),
                                            ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Alamat Toko & Logo')
                                    ->description('Informasi alamat lengkap dan logo toko')
                                    ->schema([
                                        Textarea::make('address')
                                            ->label('Alamat Lengkap')
                                            ->rows(3)
                                            ->columnSpanFull()
                                            ->placeholder('Jl. Merdeka No. 123, RT/RW 01/01, Kelurahan, Kecamatan, Kabupaten/Kota')
                                            ->required(),

                                        FileUpload::make('logo')
                                            ->label('Logo Toko')
                                            ->image()
                                            ->imageEditor()
                                            ->imageEditorAspectRatios([
                                                '16:9',
                                                '4:3',
                                                '1:1',
                                            ])
                                            ->maxSize(2048)
                                            ->directory('stores/logos')
                                            ->disk('public')
                                            ->helperText('Format: JPG, PNG, WEBP. Maksimal 2MB. Rekomendasi: 1:1 untuk logo'),
                                    ])
                                    ->collapsible(),
                            ]),

                        // Tab 2: Jam Operasional
                        Tab::make('Jam Operasional')
                            ->icon(Heroicon::MapPin)
                            ->schema([
                                Section::make('Jam Operasional')
                                    ->description('Atur jam buka toko untuk setiap hari dalam seminggu')
                                    ->schema([
                                        Repeater::make('operating_hours')
                                            ->hiddenLabel()
                                            ->schema([
                                                Grid::make(2)
                                                    ->schema([
                                                        TextInput::make('day')
                                                            ->label('Hari')
                                                            ->required()
                                                            ->placeholder('Senin, Selasa, dll'),

                                                        TextInput::make('hours')
                                                            ->label('Jam')
                                                            ->required()
                                                            ->placeholder('08:00-17:00'),
                                                    ]),
                                            ])
                                            ->defaultItems(5)
                                            ->addActionLabel('Tambah Hari')
                                            ->collapsible()
                                            ->columnSpanFull(),
                                    ])
                                    ->collapsible(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
