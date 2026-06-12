<?php

namespace App\Filament\Resources\Stores\Schemas;

use App\Rules\SecureImageUpload;
use App\Support\UploadHelper;
use Cheesegrits\FilamentGoogleMaps\Fields\Map;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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
                                                    ->default(true)
                                                    ->reactive(),
                                            ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Alamat Toko & Logo')
                                    ->description('Informasi alamat lengkap dan logo toko')
                                    ->schema([
                                        Hidden::make('address_is_manual')
                                            ->default(false)
                                            ->dehydrated(false),

                                        TextInput::make('geocomplete_query')
                                            ->label('Cari lokasi di Google')
                                            ->hiddenOn('view')
                                            ->placeholder('Ketik nama jalan, kelurahan, atau kota lalu pilih dari daftar')
                                            ->helperText('Hanya untuk menemukan titik di peta. Alamat resmi toko tetap di kolom “Alamat lengkap” di bawah.')
                                            ->dehydrated(false)
                                            ->maxLength(255)
                                            ->columnSpanFull()
                                            ->live()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get): void {
                                                if (! filled($state)) {
                                                    return;
                                                }

                                                if ($get('address_is_manual')) {
                                                    return;
                                                }

                                                $set('address', $state);
                                            }),

                                        Map::make('location')
                                            ->label('Lokasi di peta')
                                            ->hiddenOn('view')
                                            ->helperText('Cari alamat di kolom di atas, geser pin, atau gunakan lokasi perangkat. Koordinat tersimpan otomatis.')
                                            ->columnSpanFull()
                                            ->mapControls([
                                                'mapTypeControl' => true,
                                                'scaleControl' => true,
                                                'streetViewControl' => false,
                                                'rotateControl' => false,
                                                'fullscreenControl' => true,
                                                'searchBoxControl' => false,
                                                'zoomControl' => true,
                                            ])
                                            ->height('420px')
                                            ->defaultZoom(16)
                                            ->defaultLocation([-6.2744, 106.4855])
                                            ->autocomplete(
                                                fieldName: 'geocomplete_query',
                                                countries: ['id'],
                                            )
                                            ->autocompleteReverse()
                                            ->draggable()
                                            ->clickable()
                                            ->geolocate()
                                            ->geolocateLabel('Gunakan lokasi saya')
                                            ->when(app()->isLocal(), fn(Map $map) => $map->debug())
                                            ->reactive()
                                            ->afterStateUpdated(function ($state, callable $set): void {
                                                if (! is_array($state)) {
                                                    return;
                                                }

                                                if (! isset($state['lat'], $state['lng'])) {
                                                    return;
                                                }

                                                $set('latitude', $state['lat']);
                                                $set('longitude', $state['lng']);
                                            }),

                                        Hidden::make('latitude')
                                            ->dehydrated(),

                                        Hidden::make('longitude')
                                            ->dehydrated(),

                                        Textarea::make('address')
                                            ->label('Alamat Lengkap')
                                            ->rows(3)
                                            ->columnSpanFull()
                                            ->placeholder('Jl. Merdeka No. 123, RT/RW 01/01, Kelurahan, Kecamatan, Kabupaten/Kota')
                                            ->live()
                                            ->afterStateUpdated(function ($state, callable $set): void {
                                                if (filled($state)) {
                                                    $set('address_is_manual', true);
                                                }
                                            })
                                            ->required(),

                                        FileUpload::make('logo')
                                            ->label('Logo Toko')
                                            ->image()
                                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                                            ->rules([new SecureImageUpload])
                                            ->validationMessages([
                                                'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                                            ])
                                            ->imageEditor()
                                            ->imageEditorAspectRatios([
                                                '16:9',
                                                '4:3',
                                                '1:1',
                                            ])
                                            ->maxSize(2048)
                                            ->directory('stores/logos')
                                            ->disk('s3-proxy')
                                            ->visibility('public')
                                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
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
                                            ->defaultItems(1)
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
