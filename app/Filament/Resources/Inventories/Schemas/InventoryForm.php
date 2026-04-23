<?php

namespace App\Filament\Resources\Inventories\Schemas;

use App\Models\Product;
use App\Models\Store;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;

class InventoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Stock Toko')
                    ->collapsible()
                    ->schema([
                        Select::make('store_id')
                            ->label('Toko')
                            ->options(function () {
                                return Store::query()
                                    ->where('is_official', true)
                                    ->where('is_active', true)
                                    ->pluck('name', 'id');
                            })
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live()
                            ->helperText('Pilih toko official untuk mengelola stok'),

                        ToggleButtons::make('type')
                            ->label('Tipe Stok')
                            ->options([
                                'in' => 'Masuk',
                                'out' => 'Keluar',
                                'adjustment' => 'Penyesuaian',
                            ])
                            ->colors([
                                'in' => 'success',
                                'out' => 'danger',
                                'adjustment' => 'warning',
                            ])
                            ->icons([
                                'in' => 'heroicon-o-arrow-down-circle',
                                'out' => 'heroicon-o-arrow-up-circle',
                                'adjustment' => 'heroicon-o-adjustments-horizontal',
                            ])
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state, callable $set) => $set('source', null))
                            ->inline(),

                        Select::make('source')
                            ->label('Sumber')
                            ->options(function (callable $get) {
                                $type = $get('type');

                                if ($type === 'in') {
                                    return [
                                        'purchase' => 'Penambahan Stock',
                                        'other' => 'Lainnya',
                                    ];
                                }

                                if ($type === 'out') {
                                    return [
                                        'damaged' => 'Barang Rusak',
                                        'expired' => 'Kadaluarsa',
                                        'lost' => 'Hilang',
                                        'other' => 'Lainnya',
                                    ];
                                }

                                if ($type === 'adjustment') {
                                    return [
                                        'opname' => 'Stock Opname',
                                        'correction' => 'Koreksi Data',
                                        'other' => 'Lainnya',
                                    ];
                                }

                                return [];
                            })
                            ->required()
                            ->live()
                            ->visible(fn (callable $get) => filled($get('type'))),

                        ToggleButtons::make('payment_method_type')
                            ->label('Metode Pembayaran')
                            ->options([
                                'cash' => 'Tunai',
                                'bank' => 'Bank Transfer',
                                'utang' => 'Utang/Kredit',
                            ])
                            ->default('cash')
                            ->required()
                            ->inline()
                            ->visible(fn (callable $get) => $get('type') === 'in')
                            ->helperText('Metode pembayaran untuk pembelian barang. Akan digunakan untuk jurnal pembelian.'),

                        DatePicker::make('purchased_at')
                            ->label('Tanggal Pembelian')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->default(fn () => now()->toDateString())
                            ->required(fn (callable $get): bool => $get('type') === 'in')
                            ->visible(fn (callable $get): bool => $get('type') === 'in')
                            ->helperText('Pilih tanggal saat pembelian dilakukan. Tanggal ini digunakan untuk pencatatan transaksi secara otomatis.'),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3)
                            ->placeholder('Tambahkan catatan jika diperlukan')
                            ->columnSpanFull(),
                    ]),

                Section::make('Detail Produk')
                    ->schema([
                        Repeater::make('inventoryItems')
                            ->relationship()
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set) {
                                self::recalculateTotals($get, $set);
                            })
                            ->schema([
                                Select::make('product_id')
                                    ->label('Produk')
                                    ->options(function (callable $get) {
                                        $storeId = $get('../../store_id');

                                        if (! $storeId) {
                                            return [];
                                        }

                                        // Get products from selected store only
                                        return Product::query()
                                            ->where('store_id', $storeId)
                                            ->where('is_active', true)
                                            ->get()
                                            ->mapWithKeys(function ($product) {
                                                return [$product->id => "{$product->name} - {$product->sku}"];
                                            });
                                    })
                                    ->required()
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                        if ($state) {
                                            $product = Product::find($state);
                                            if ($product) {
                                                $set('cost_price', $product->purchase_price ?? 0);
                                                $set('stock', $product->stock_quantity ?? 0);
                                            }
                                        } else {
                                            $set('cost_price', 0);
                                            $set('stock', 0);
                                        }

                                        self::recalculateTotals($get, $set);
                                    })
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->helperText('Pilih produk dari toko yang dipilih')
                                    ->columnSpan(2),

                                TextInput::make('cost_price')
                                    ->label('Harga Beli')
                                    ->numeric()
                                    ->required(function (callable $get): bool {
                                        $type = $get('../../type');

                                        if ($type === 'in') {
                                            return true;
                                        }

                                        if ($type === 'adjustment') {
                                            $stock = (int) ($get('stock') ?? 0);
                                            $target = (int) ($get('quantity') ?? 0);

                                            // Wajib isi biaya kalau adjustment menambah stok (found stock/correction).
                                            return $target > $stock;
                                        }

                                        return false;
                                    })
                                    ->prefix('Rp')
                                    ->step(0.01)
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        self::recalculateTotals($get, $set);
                                    })
                                    ->visible(fn (callable $get) => in_array($get('../../type'), ['in', 'out', 'adjustment']))
                                    ->helperText(fn (callable $get) => $get('../../type') === 'adjustment'
                                        ? 'Untuk adjustment naik (stok bertambah), isi harga pokok agar FIFO & jurnal HPP akurat.'
                                        : null)
                                    ->columnSpan(1),

                                TextInput::make('stock')
                                    ->label('Stock Saat Ini')
                                    ->numeric()
                                    ->disabled()
                                    ->dehydrated()
                                    ->default(0)
                                    ->columnSpan(1),

                                TextInput::make('quantity')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->default(1)
                                    ->required()
                                    ->minValue(1)
                                    ->helperText(fn (callable $get) => $get('../../type') === 'adjustment'
                                        ? 'Untuk adjustment, nilai ini adalah stok akhir (hasil opname/koreksi), bukan selisih.'
                                        : null)
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        self::recalculateTotals($get, $set);
                                    })
                                    ->columnSpan(1),
                            ])
                            ->columns(5)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah Produk')
                            ->itemLabel(
                                fn (array $state): ?string => $state['product_id']
                                    ? Product::find($state['product_id'])?->name
                                    : 'Produk Baru'
                            ),

                        TextInput::make('total')
                            ->label('Total Biaya')
                            ->numeric()
                            ->disabled()
                            ->dehydrated()
                            ->prefix('Rp')
                            ->default(0)
                            ->helperText('Total biaya semua produk')
                            ->columnSpanFull(),
                    ]),
            ])->columns(1);
    }

    protected static function recalculateTotals(callable $get, callable $set): void
    {
        $items = $get('inventoryItems');
        $setTotal = function ($value) use ($set) {
            $set('total', $value);
        };

        if (is_null($items)) {
            $items = $get('../../inventoryItems');
            $setTotal = function ($value) use ($set) {
                $set('../../total', $value);
            };
        }

        $type = $get('type');

        if (is_null($type)) {
            $type = $get('../../type');
        }

        if ($type === 'adjustment') {
            $setTotal(0);

            return;
        }

        $collection = Collection::make($items ?? []);

        $total = $collection->sum(function ($item) {
            $quantity = (float) ($item['quantity'] ?? 0);
            $costPrice = (float) ($item['cost_price'] ?? 0);

            return $quantity * $costPrice;
        });

        $setTotal($total);
    }
}
