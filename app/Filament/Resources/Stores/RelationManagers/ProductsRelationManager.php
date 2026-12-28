<?php

namespace App\Filament\Resources\Stores\RelationManagers;

use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Support\UploadHelper;
use Filament\Actions\AssociateAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Produk Toko';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        $totalProducts = $ownerRecord->products()->ownGoods()->count();
        $activeProducts = $ownerRecord->products()->ownGoods()->where('is_active', true)->count();
        $featuredProducts = $ownerRecord->products()->ownGoods()->where('is_featured', true)->count();

        return Tab::make('Produk Toko')
            ->icon('heroicon-m-cube')
            ->badge($totalProducts)
            ->badgeColor(fn () => match (true) {
                $totalProducts === 0 => 'gray',
                $totalProducts < 10 => 'warning',
                default => 'success'
            })
            ->badgeTooltip("Total: {$totalProducts} produk | Aktif: {$activeProducts} | Unggulan: {$featuredProducts}");
    }

    public function form(Schema $schema): Schema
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
                                            ->relationship('categories', 'name', modifyQueryUsing: function ($query, $livewire) {
                                                // Filter categories based on store type
                                                $storeType = $livewire->ownerRecord->store_type;

                                                return $query->where('type', $storeType);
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
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0)
                                                    ->helperText('Harga beli dari supplier'),

                                                TextInput::make('selling_price')
                                                    ->label('Harga Jual')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0)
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
                                                    ->disabled(fn (RelationManager $livewire): bool => (bool) $livewire->getOwnerRecord()->is_official)
                                                    ->helperText(fn (RelationManager $livewire): string => $livewire->getOwnerRecord()->is_official
                                                        ? 'Stok toko official dikelola via menu Inventory'
                                                        : 'Jumlah stok awal produk'),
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
                                            ->helperText('Tanggal kadaluarsa produk (opsional)'),
                                    ])
                                    ->visible(fn ($livewire) => $livewire->ownerRecord->store_type === 'pharmacy'),

                                Section::make('Gambar Produk')
                                    ->description('Upload gambar produk')
                                    ->schema([
                                        FileUpload::make('images')
                                            ->hiddenLabel()
                                            ->image()
                                            ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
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

    public function table(Table $table): Table
    {
        return ProductsTable::configure($table)
            ->headerActions([
                // CreateAction::make()
                //     ->label('Tambah Produk')
                //     ->icon('heroicon-o-plus')
                //     ->modalHeading('Tambah Produk')
                //     ->mutateFormDataUsing(function (array $data, $livewire): array {
                //         // Auto-fill store_id and type from the owner record
                //         $data['store_id'] = $livewire->ownerRecord->id;
                //         $data['type'] = $livewire->ownerRecord->store_type;

                //         return $data;
                //     }),
                AssociateAction::make()
                    ->label('Hubungkan Produk')
                    ->icon('heroicon-o-link'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                // DissociateAction::make()
                //     ->label('Lepas Hubungan')
                //     ->icon('heroicon-o-x-mark')
                //     ->requiresConfirmation(),
                // DeleteAction::make()
                //     ->label('Hapus')
                //     ->icon('heroicon-o-trash')
                //     ->requiresConfirmation(),
                ForceDeleteAction::make()
                    ->label('Hapus Permanen')
                    ->icon('heroicon-o-x-mark')
                    ->requiresConfirmation(),
                RestoreAction::make()
                    ->label('Pulihkan')
                    ->icon('heroicon-o-arrow-uturn-left'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // DissociateBulkAction::make()
                    //     ->label('Lepas Hubungan'),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make()
                        ->label('Hapus Permanen'),
                    RestoreBulkAction::make()
                        ->label('Pulihkan'),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
