<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Store;
use App\Rules\SecureImageUpload;
use App\Support\CurrencyInputHelper;
use App\Support\SimkopdesNationalProductForm;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Unique;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->compact()
                    ->visibleOn(['create', 'edit'])
                    ->hidden(fn (): bool => count(ProductResource::kindOptions()) < 2)
                    ->schema([
                        Radio::make('kind')
                            ->hiddenLabel()
                            ->inline()
                            ->options(fn (): array => ProductResource::kindOptions())
                            ->default(fn ($livewire): ?string => ProductResource::allowedKind($livewire instanceof CreateProduct ? $livewire->kind : null))
                            ->required()
                            ->live()
                            ->disabledOn('edit'),
                    ]),
                ConsignedProductForm::make($schema->getOperation() === 'edit')
                    ->visible(fn (Get $get): bool => $get('kind') === ProductResource::KIND_CONSIGNED),
                Tabs::make('ProductTabs')
                    ->visible(fn (Get $get): bool => $get('kind') !== ProductResource::KIND_CONSIGNED)
                    ->tabs([
                        Tab::make('Informasi Dasar')
                            ->icon('heroicon-o-information-circle')
                            ->schema([
                                Section::make('Data Produk')
                                    ->description('Informasi dasar produk')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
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
                                                    ->live(),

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
                                                    ->afterStateUpdated(function ($state, callable $set) {
                                                        $set('store_id', null);
                                                    }),

                                                Toggle::make('use_multi_units')
                                                    ->label('Gunakan Multi Satuan?')
                                                    ->default(false)
                                                    ->dehydrated(false)
                                                    ->live()
                                                    ->afterStateHydrated(function (Toggle $component, $record): void {
                                                        if (! $record) {
                                                            return;
                                                        }

                                                        $component->state($record->units()->count() > 1);
                                                    })
                                                    ->helperText('Jika OFF, cukup isi satuan dasar + harga dasar. Sistem akan otomatis membuat 1 satuan default.')
                                                    ->columnSpanFull(),

                                                Select::make('simkopdes_product_code')
                                                    ->label('Produk Nasional')
                                                    ->helperText('Ketik minimal 2 huruf (mis. kopi) untuk mencari ke SIMKOPDES. Pilih BARANG LAINNYA jika tidak ditemukan.')
                                                    ->searchable()
                                                    ->preload()
                                                    ->options(fn (): array => SimkopdesNationalProductForm::searchOptions(''))
                                                    ->getSearchResultsUsing(
                                                        fn (string $search): array => SimkopdesNationalProductForm::searchOptions($search),
                                                    )
                                                    ->getOptionLabelUsing(
                                                        fn (?string $value): ?string => SimkopdesNationalProductForm::optionLabel($value),
                                                    )
                                                    ->required(fn (): bool => SimkopdesNationalProductForm::isEnabled())
                                                    ->visible(fn (): bool => SimkopdesNationalProductForm::isEnabled())
                                                    ->live()
                                                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                                                        SimkopdesNationalProductForm::applySelection($state, $set, $get);
                                                    }),

                                                TextInput::make('name')
                                                    ->label('Nama Produk')
                                                    ->placeholder('Contoh: Beras Premium 5kg')
                                                    ->required()
                                                    ->maxLength(200),

                                                TextInput::make('sku')
                                                    ->label('SKU')
                                                    ->placeholder('Auto-generate jika kosong')
                                                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('cooperative_id', Filament::getTenant()->id))
                                                    ->maxLength(100)
                                                    ->helperText('Kode unik produk. Otomatis di-generate jika tidak diisi.'),

                                                TextInput::make('barcode')
                                                    ->label('Barcode')
                                                    ->placeholder('Auto-generate jika kosong')
                                                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('cooperative_id', Filament::getTenant()->id))
                                                    ->maxLength(100)
                                                    ->helperText('Barcode 13 digit untuk scan di POS. Otomatis di-generate jika tidak diisi.'),

                                                Select::make('unit')
                                                    ->label('Satuan')
                                                    ->options([
                                                        // Satuan umum
                                                        'pcs' => 'Pcs',
                                                        'unit' => 'Unit',
                                                        'set' => 'Set',
                                                        'pasang' => 'Pasang',
                                                        'buah' => 'Buah',
                                                        'lembar' => 'Lembar',
                                                        'batang' => 'Batang',
                                                        'bungkus' => 'Bungkus',
                                                        'sachet' => 'Sachet',
                                                        'kardus' => 'Kardus',
                                                        'box' => 'Box',
                                                        'pack' => 'Pack',
                                                        'dus' => 'Dus',
                                                        'kaleng' => 'Kaleng',
                                                        'botol' => 'Botol',
                                                        'tube' => 'Tube',
                                                        'roll' => 'Roll',
                                                        'lusin' => 'Lusin',
                                                        'gross' => 'Gross',
                                                        'rim' => 'Rim',
                                                        'bal' => 'Bal',
                                                        // Satuan berat
                                                        'kg' => 'Kg',
                                                        'gr' => 'Gr',
                                                        'ons' => 'Ons',
                                                        'ton' => 'Ton',
                                                        // Satuan volume/cairan
                                                        'liter' => 'Liter',
                                                        'ml' => 'Ml (Mililiter)',
                                                        'cc' => 'Cc (Centimeter Kubik)',
                                                        'galon' => 'Galon',
                                                        // Satuan panjang
                                                        'meter' => 'Meter',
                                                        'cm' => 'Cm (Centimeter)',
                                                        'm2' => 'M² (Meter Persegi)',
                                                        'm3' => 'M³ (Meter Kubik)',
                                                    ])
                                                    ->searchable()
                                                    ->required()
                                                    ->placeholder('Pilih satuan produk')
                                                    ->helperText('Pilih satuan yang sesuai untuk produk'),

                                                DatePicker::make('expiry_date')
                                                    ->label('Tanggal Kadaluarsa')
                                                    ->helperText('Tanggal kadaluarsa produk (opsional)'),

                                                RichEditor::make('description')
                                                    ->label('Deskripsi Produk')
                                                    ->placeholder('Deskripsikan produk secara detail...'),

                                                Select::make('categories')
                                                    ->label('Kategori')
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
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->disabled(function ($get, $record) {
                                                        // Toko official: purchase_price disabled (hanya via inventory)
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);

                                                            return $store?->is_official ?? false;
                                                        }

                                                        return false;
                                                    })
                                                    ->helperText(function ($get, $record) {
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);
                                                            if ($store?->is_official) {
                                                                return '🔒 Harga beli untuk toko official hanya bisa diinput melalui menu Inventory.';
                                                            }
                                                        }

                                                        return 'Harga beli produk untuk toko reguler.';
                                                    }),

                                                TextInput::make('selling_price')
                                                    ->label('Harga Jual')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0)
                                                    ->helperText('Harga jual ke customer (non-anggota / default).'),

                                                TextInput::make('member_selling_price')
                                                    ->label('Harga jual anggota')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->rules([
                                                        fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
                                                            if ($value === null || $value === '') {
                                                                return;
                                                            }

                                                            $memberPrice = CurrencyInputHelper::parseRupiah($value);
                                                            $sellingPrice = CurrencyInputHelper::parseRupiah($get('selling_price'));

                                                            if ($memberPrice > $sellingPrice) {
                                                                $fail('Harga jual anggota tidak boleh lebih besar dari harga jual umum.');
                                                            }
                                                        },
                                                    ])
                                                    ->helperText('Opsional. Jika diisi, harga ini dipakai di POS saat pembeli dipilih sebagai anggota. Kosongkan jika anggota sama dengan harga umum.'),

                                                TextInput::make('weight')
                                                    ->label('Berat (kg)')
                                                    ->numeric()
                                                    ->step(0.01)
                                                    ->suffix('kg')
                                                    ->helperText('Berat produk untuk pengiriman'),

                                                TextInput::make('stock_quantity')
                                                    ->label(function ($get, $record) {
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);
                                                            if ($store?->is_official) {
                                                                return $record ? 'Stok Saat Ini' : 'Stok Awal';
                                                            }
                                                        }

                                                        return 'Stok';
                                                    })
                                                    ->numeric()
                                                    ->required()
                                                    ->default(0)
                                                    ->disabled(function ($get, $record) {
                                                        // Toko official: stock disabled (hanya via inventory)
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);

                                                            return $store?->is_official ?? false;
                                                        }

                                                        return false;
                                                    })
                                                    ->helperText(function ($get, $record) {
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);
                                                            if ($store?->is_official) {
                                                                return '🔒 Stok toko official dikelola via menu Inventory';
                                                            }
                                                        }

                                                        return 'Jumlah stok produk (bisa diubah kapan saja untuk toko reguler)';
                                                    })
                                                    ->suffix(function ($get, $record) {
                                                        $storeId = $get('store_id') ?? $record?->store_id;
                                                        if ($storeId) {
                                                            $store = Store::find($storeId);
                                                            if ($store?->is_official) {
                                                                return '🔒';
                                                            }
                                                        }

                                                        return 'unit';
                                                    }),

                                                TextEntry::make('stock_in_larger_units')
                                                    ->label('Stok dalam Satuan Lain')
                                                    ->state(fn (?Product $record): array => $record?->largerUnits()
                                                        ->map(fn (ProductUnit $unit): string => "{$unit->label}: ".$unit->stockText((int) $record->stock_quantity, $record->unit ?: 'pcs'))
                                                        ->all() ?? [])
                                                    ->listWithLineBreaks()
                                                    ->visible(fn (?Product $record): bool => $record?->largerUnits()->isNotEmpty() ?? false),
                                            ]),
                                    ]),
                            ]),

                        Tab::make('Satuan & Harga')
                            ->icon('heroicon-o-scale')
                            ->visible(fn (Get $get): bool => (bool) $get('use_multi_units'))
                            ->schema([
                                Section::make('Multi Satuan Penjualan')
                                    ->description('Atur beberapa satuan penjualan (pcs, pack, dus, dll) beserta harganya. Jika diisi, harga di tab "Harga & Stok" menjadi fallback untuk produk lama.')
                                    ->schema([
                                        Repeater::make('units')
                                            ->relationship()
                                            ->hiddenLabel()
                                            ->rule(function (Get $get): \Closure {
                                                return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                                    if (! ((bool) $get('use_multi_units'))) {
                                                        return;
                                                    }

                                                    $rows = Arr::wrap($value);
                                                    if (count($rows) < 1) {
                                                        $fail('Tambahkan minimal 1 satuan sebelum menyimpan produk.');
                                                    }
                                                };
                                            })
                                            ->helperText(function (Get $get, $state): string {
                                                if (! ((bool) $get('use_multi_units'))) {
                                                    return 'Mode multi satuan OFF. Untuk produk biasa, tab ini tidak perlu diisi.';
                                                }

                                                $rows = Arr::wrap($state);

                                                return count($rows) < 1
                                                    ? '⚠ Tambahkan minimal 1 satuan sebelum menyimpan produk.'
                                                    : 'Atur satuan tambahan dan harga per satuan sesuai kebutuhan.';
                                            })
                                            ->schema([
                                                Grid::make(2)
                                                    ->schema([
                                                        TextInput::make('label')
                                                            ->label('Label Satuan')
                                                            ->placeholder('Contoh: Dus (24 Pcs)')
                                                            ->required()
                                                            ->maxLength(100),

                                                        TextInput::make('unit')
                                                            ->label('Kode Satuan')
                                                            ->placeholder('Contoh: dus')
                                                            ->required()
                                                            ->maxLength(50),

                                                        TextInput::make('conversion_factor')
                                                            ->label('Konversi ke Base Unit')
                                                            ->numeric()
                                                            ->integer()
                                                            ->required()
                                                            ->default(1)
                                                            ->minValue(1)
                                                            ->helperText('Berapa base unit dalam 1 satuan ini. Contoh: 1 dus = 24 pcs → isi 24.'),

                                                        TextInput::make('selling_price')
                                                            ->label('Harga Jual')
                                                            ->prefix('Rp')
                                                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                            ->numeric()
                                                            ->required()
                                                            ->minValue(0)
                                                            ->helperText('Harga tetap untuk satuan ini.'),

                                                        TextInput::make('member_selling_price')
                                                            ->label('Harga Anggota')
                                                            ->prefix('Rp')
                                                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                            ->numeric()
                                                            ->nullable()
                                                            ->minValue(0)
                                                            ->helperText('Kosongkan jika sama dengan harga umum.'),

                                                        TextInput::make('sort_order')
                                                            ->label('Urutan Tampil')
                                                            ->numeric()
                                                            ->integer()
                                                            ->default(0)
                                                            ->minValue(0),
                                                    ]),

                                                Grid::make(2)
                                                    ->schema([
                                                        Toggle::make('is_default')
                                                            ->label('Satuan Default')
                                                            ->helperText('Satuan yang ditampilkan pertama di POS dan storefront.')
                                                            ->onColor('success'),

                                                        Toggle::make('is_active')
                                                            ->label('Aktif')
                                                            ->default(true)
                                                            ->onColor('success'),
                                                    ]),

                                                Section::make('Tier Harga Grosir')
                                                    ->description('Opsional: atur harga grosir bertingkat untuk satuan ini.')
                                                    ->collapsed()
                                                    ->schema([
                                                        Repeater::make('tiers')
                                                            ->relationship()
                                                            ->hiddenLabel()
                                                            ->schema([
                                                                Grid::make(3)
                                                                    ->schema([
                                                                        TextInput::make('min_quantity')
                                                                            ->label('Min Qty')
                                                                            ->numeric()
                                                                            ->integer()
                                                                            ->required()
                                                                            ->minValue(1)
                                                                            ->helperText('Minimum qty untuk mendapat harga ini.'),

                                                                        TextInput::make('price')
                                                                            ->label('Harga')
                                                                            ->prefix('Rp')
                                                                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                                            ->numeric()
                                                                            ->required()
                                                                            ->minValue(0),

                                                                        TextInput::make('member_price')
                                                                            ->label('Harga Anggota')
                                                                            ->prefix('Rp')
                                                                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                                            ->numeric()
                                                                            ->nullable()
                                                                            ->minValue(0),
                                                                    ]),
                                                            ])
                                                            ->addActionLabel('+ Tambah Tier Harga')
                                                            ->defaultItems(0),
                                                    ]),
                                            ])
                                            ->addActionLabel('+ Tambah Satuan')
                                            ->defaultItems(0)
                                            ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                                            ->collapsible()
                                            ->columnSpanFull()
                                            ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                                                $data['cooperative_id'] = Filament::getTenant()->id;

                                                return $data;
                                            }),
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
                                    ])
                                    ->visible(fn ($get) => $get('type') === 'pharmacy'),

                                Section::make('Gambar Produk')
                                    ->description('Upload gambar produk')
                                    ->schema([
                                        FileUpload::make('images')
                                            ->hiddenLabel()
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
                                            ->multiple()
                                            ->reorderable()
                                            ->maxFiles(10)
                                            ->maxSize(2048)
                                            ->directory('products/images')
                                            ->disk('s3-proxy')
                                            ->visibility('public')
                                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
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
