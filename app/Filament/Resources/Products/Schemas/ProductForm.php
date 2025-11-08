<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\RawJs;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('ProductTabs')
                    ->tabs([
                        Tab::make('Informasi Dasar')
                            ->icon('heroicon-o-information-circle')
                            ->schema([
                                Section::make('Data Produk')
                                    ->description('Informasi dasar produk')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('name')
                                                    ->label('Nama Produk')
                                                    ->placeholder('Contoh: Beras Premium 5kg')
                                                    ->required()
                                                    ->maxLength(200)
                                                    ->columnSpan(2),

                                                TextInput::make('sku')
                                                    ->label('SKU')
                                                    ->placeholder('BR-001-2024')
                                                    ->unique()
                                                    ->maxLength(100)
                                                    ->helperText('Kode unik produk (opsional)'),

                                                TextInput::make('unit')
                                                    ->label('Satuan')
                                                    ->placeholder('pcs, kg, liter, dll')
                                                    ->required()
                                                    ->maxLength(50),

                                                ToggleButtons::make('type')
                                                    ->label('Tipe Produk')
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
                                                    ->default('grocery')
                                                    ->inline()
                                                    ->required()
                                                    ->live()
                                                    ->columnSpan(2),

                                                Select::make('store_id')
                                                    ->label('Toko')
                                                    ->relationship('store', 'name', modifyQueryUsing: function ($query, $get) {
                                                        $type = $get('type');
                                                        if ($type) {
                                                            return $query->where('store_type', $type);
                                                        }
                                                        return $query;
                                                    })
                                                    ->searchable()
                                                    ->preload()
                                                    ->required()
                                                    ->live()
                                                    ->columnSpan(2),

                                                RichEditor::make('description')
                                                    ->label('Deskripsi Produk')
                                                    ->columnSpanFull()
                                                    ->placeholder('Deskripsikan produk secara detail...'),
                                            ]),
                                    ]),

                                Section::make('Kategori Produk')
                                    ->description('Pilih kategori untuk produk')
                                    ->schema([
                                        Select::make('categories')
                                            ->hiddenLabel()
                                            ->relationship('categories', 'name', modifyQueryUsing: function ($query, $get) {
                                                $type = $get('type');
                                                if ($type) {
                                                    return $query->where('type', $type);
                                                }
                                                return $query;
                                            })
                                            ->multiple()
                                            ->searchable()
                                            ->preload()
                                            ->placeholder('Pilih kategori produk')
                                            ->helperText('Produk bisa memiliki lebih dari satu kategori'),
                                    ]),
                            ]),

                        Tab::make('Harga & Stok')
                            ->icon('heroicon-o-currency-dollar')
                            ->schema([
                                Section::make('Informasi Harga')
                                    ->description('Pengaturan harga produk')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('purchase_price')
                                                    ->label('Harga Beli')
                                                    ->numeric()
                                                    ->prefix('Rp')
                                                    ->mask(RawJs::make('$money($input)'))
                                                    ->stripCharacters(',')
                                                    ->required()
                                                    ->step(0.01)
                                                    ->helperText('Harga beli dari supplier'),

                                                TextInput::make('selling_price')
                                                    ->label('Harga Jual')
                                                    ->numeric()
                                                    ->prefix('Rp')
                                                    ->mask(RawJs::make('$money($input)'))
                                                    ->stripCharacters(',')
                                                    ->required()
                                                    ->step(0.01)
                                                    ->helperText('Harga jual ke customer'),

                                                TextInput::make('weight')
                                                    ->label('Berat (kg)')
                                                    ->numeric()
                                                    ->step(0.01)
                                                    ->suffix('kg')
                                                    ->helperText('Berat produk untuk pengiriman'),

                                                TextInput::make('stock_quantity')
                                                    ->label('Stok Awal')
                                                    ->numeric()
                                                    ->required()
                                                    ->default(0)
                                                    ->helperText('Jumlah stok awal produk'),
                                            ]),
                                    ]),
                            ]),

                        Tab::make('Detail Tambahan')
                            ->icon('heroicon-o-cog-6-tooth')
                            ->schema([
                                Section::make('Informasi Apotek')
                                    ->description('Khusus untuk produk apotek')
                                    ->schema([
                                        Toggle::make('requires_prescription')
                                            ->label('Memerlukan Resep')
                                            ->onIcon('heroicon-o-document-text')
                                            ->offIcon('heroicon-o-document-text')
                                            ->onColor('success')
                                            ->offColor('gray')
                                            ->helperText('Centang jika produk memerlukan resep dokter'),

                                        DatePicker::make('expiry_date')
                                            ->label('Tanggal Kadaluarsa')
                                            ->format('d/m/Y')
                                            ->native(false)
                                            ->displayFormat('d/m/Y')
                                            ->helperText('Tanggal kadaluarsa produk (opsional)'),
                                    ])
                                    ->visible(fn($get) => $get('type') === 'pharmacy'),

                                Section::make('Gambar Produk')
                                    ->description('Upload gambar produk')
                                    ->schema([
                                        FileUpload::make('images')
                                            ->hiddenLabel()
                                            ->image()
                                            ->imageEditor()
                                            ->imageEditorAspectRatios([
                                                '16:9',
                                                '4:3',
                                                '1:1',
                                            ])
                                            ->multiple()
                                            ->reorderable()
                                            ->maxFiles(10)
                                            ->maxSize(2048)
                                            ->directory('products/images')
                                            ->disk('public')
                                            ->visibility('public')
                                            ->helperText('Format: JPG, PNG, WEBP. Maksimal 2MB per file. Rekomendasi: 16:9 atau 4:3')
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Pengaturan Stok')
                                    ->description('Kontrol stok dan ketersediaan')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                Toggle::make('is_featured')
                                                    ->label('Produk Unggulan')
                                                    ->onIcon('heroicon-o-star')
                                                    ->offIcon('heroicon-o-star')
                                                    ->helperText('Tampilkan di halaman utama'),

                                                Toggle::make('is_active')
                                                    ->label('Status Aktif')
                                                    ->default(true)
                                                    ->helperText('Produk akan ditampilkan jika aktif'),
                                            ]),
                                    ]),
                            ]),
                    ])
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }
}
