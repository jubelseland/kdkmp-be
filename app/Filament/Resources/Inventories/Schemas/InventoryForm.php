<?php

namespace App\Filament\Resources\Inventories\Schemas;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\ProductUnit;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
                            ->options(fn (): Collection => self::storeOptions())
                            // Hanya satu toko: langsung terpakai. Dua toko atau lebih: pengguna memilih sendiri.
                            ->default(fn (): ?int => self::storeOptions()->count() === 1 ? self::storeOptions()->keys()->first() : null)
                            ->selectablePlaceholder(fn (): bool => self::storeOptions()->count() !== 1)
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
                            ->disabledOn('edit')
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

                        TextInput::make('source_note')
                            ->label('Keterangan Sumber Lainnya')
                            ->placeholder(fn (callable $get): string => match ($get('type')) {
                                'out' => 'Contoh: dipakai untuk kegiatan koperasi',
                                'adjustment' => 'Contoh: salah hitung saat serah terima',
                                default => 'Contoh: pembelian mendadak di pasar',
                            })
                            ->required()
                            ->maxLength(100)
                            ->visible(fn (callable $get): bool => filled($get('type')) && $get('source') === 'other')
                            ->helperText('Tulis sumber yang tidak ada di pilihan. Keterangan ini tampil di daftar stok dan jurnal.'),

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
                            ->hintAction(
                                Action::make('purchased_today')
                                    ->label('Hari ini')
                                    ->icon('heroicon-m-calendar-days')
                                    ->action(fn (callable $set) => $set('purchased_at', now()->toDateString()))
                            )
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
                                            ->ownGoods()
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
                                        $set('product_unit_id', null);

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
                                    ->disabled(fn (?Model $record): bool => $record instanceof InventoryItem)
                                    ->dehydrated()
                                    ->helperText(fn (?Model $record): string => $record instanceof InventoryItem
                                        ? 'Produk pada baris yang sudah disimpan tidak bisa diganti.'
                                        : 'Pilih produk dari toko yang dipilih')
                                    ->columnSpan(2),

                                TextInput::make('cost_price')
                                    ->label('Harga Beli')
                                    ->numeric()
                                    ->required(function (callable $get): bool {
                                        $type = $get('../../type');

                                        if ($type === 'adjustment') {
                                            $stock = (int) ($get('stock') ?? 0);
                                            $target = (int) ($get('quantity') ?? 0);

                                            return $target > $stock;
                                        }

                                        return false;
                                    })
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        self::recalculateTotals($get, $set);
                                    })
                                    ->visible(fn (callable $get) => in_array($get('../../type'), ['out', 'adjustment']))
                                    ->helperText(fn (callable $get) => $get('../../type') === 'adjustment'
                                        ? 'Untuk adjustment naik (stok bertambah), isi harga pokok agar FIFO & jurnal HPP akurat.'
                                        : ($get('../../type') === 'out' ? 'Diganti harga pokok FIFO saat disimpan.' : null))
                                    ->columnSpan(1),

                                TextInput::make('stock')
                                    ->label(fn (?Model $record): string => $record instanceof InventoryItem ? 'Stok Sebelum Dokumen Ini' : 'Stok Saat Ini')
                                    ->numeric()
                                    ->disabled()
                                    ->dehydrated()
                                    ->default(0)
                                    ->columnSpan(1),

                                Select::make('product_unit_id')
                                    ->label('Satuan')
                                    ->options(function (callable $get) {
                                        $productId = $get('product_id');

                                        return $productId
                                            ? ProductUnit::query()->where('product_id', $productId)->where('is_active', true)
                                                ->orderBy('conversion_factor')->pluck('label', 'id')
                                            : [];
                                    })
                                    ->placeholder(fn (callable $get): string => (Product::find($get('product_id'))?->unit ?? 'pcs').' (satuan dasar)')
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(fn (callable $get, callable $set) => self::recalculateTotals($get, $set))
                                    ->visible(fn (callable $get) => $get('../../type') === 'in')
                                    ->disabled(fn (?Model $record): bool => self::isPartlyUsed($record))
                                    ->dehydrated()
                                    ->helperText('Kosongkan untuk satuan dasar.')
                                    ->columnSpan(1),

                                TextInput::make('unit_quantity')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->required(fn (callable $get): bool => $get('../../type') === 'in')
                                    ->visible(fn (callable $get) => $get('../../type') === 'in')
                                    ->afterStateHydrated(function ($component, $state, callable $get): void {
                                        // Baris lama (sebelum ada satuan beli) tampil sebagai jumlah dalam satuan dasar.
                                        if ($state === null) {
                                            $component->state($get('quantity'));
                                        }
                                    })
                                    ->live()
                                    ->afterStateUpdated(fn (callable $get, callable $set) => self::recalculateTotals($get, $set))
                                    ->helperText(fn (?Model $record): ?string => self::isPartlyUsed($record)
                                        ? 'Hanya bisa ditambah karena sebagian barangnya sudah keluar.'
                                        : null)
                                    ->columnSpan(1),

                                TextInput::make('unit_cost_price')
                                    ->label('Harga Beli per Satuan')
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(fn (callable $get): bool => $get('../../type') === 'in')
                                    ->visible(fn (callable $get) => $get('../../type') === 'in')
                                    ->afterStateHydrated(function ($component, $state, callable $get): void {
                                        if ($state === null) {
                                            $component->state($get('cost_price'));
                                        }
                                    })
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (callable $get, callable $set) => self::recalculateTotals($get, $set))
                                    ->disabled(fn (?Model $record): bool => self::isPartlyUsed($record))
                                    ->dehydrated()
                                    ->helperText(fn (?Model $record): string => self::isPartlyUsed($record)
                                        ? 'Terkunci karena sebagian barangnya sudah keluar.'
                                        : 'Sesuai harga di nota pembelian.')
                                    ->columnSpan(1),

                                Placeholder::make('conversion_preview')
                                    ->label('Hasil Konversi')
                                    ->visible(fn (callable $get) => $get('../../type') === 'in')
                                    ->content(fn (callable $get): string => self::conversionPreview(
                                        $get('product_id'),
                                        $get('product_unit_id'),
                                        $get('unit_quantity'),
                                        $get('unit_cost_price'),
                                    ))
                                    ->columnSpanFull(),

                                TextInput::make('quantity')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->required(fn (callable $get): bool => $get('../../type') !== 'in')
                                    ->visible(fn (callable $get) => $get('../../type') !== 'in')
                                    ->minValue(fn (callable $get): int => $get('../../type') === 'adjustment' ? 0 : 1)
                                    ->helperText(fn (callable $get) => $get('../../type') === 'adjustment'
                                        ? 'Untuk adjustment, nilai ini adalah stok akhir (hasil opname/koreksi), bukan selisih.'
                                        : null)
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        self::recalculateTotals($get, $set);
                                    })
                                    ->columnSpan(1),
                            ])
                            ->columns(6)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah Produk')
                            ->deleteAction(fn (Action $action): Action => $action->hidden(
                                fn (array $arguments, Repeater $component): bool => self::cannotDelete(
                                    $component->getCachedExistingRecords()->get($arguments['item'] ?? '')
                                )
                            ))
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
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->default(0)
                            ->helperText('Total biaya semua produk')
                            ->columnSpanFull(),
                    ]),
            ])->columns(1);
    }

    /**
     * Baris barang masuk yang sebagian barangnya sudah keluar: harga, satuan, dan barisnya dikunci.
     * Hanya untuk tampilan; penolakan sebenarnya ada di InventoryItemObserver.
     */
    private static function isPartlyUsed(?Model $record): bool
    {
        return $record instanceof InventoryItem
            && $record->inventory()->value('type') === 'in'
            && (int) ProductStockLayer::query()
                ->where('inventory_item_id', $record->getKey())
                ->where('product_id', $record->product_id)
                ->sum('quantity_remaining') !== (int) $record->quantity;
    }

    private static function cannotDelete(?Model $record): bool
    {
        return self::isPartlyUsed($record)
            || ($record instanceof InventoryItem && $record->inventory()->value('type') === 'adjustment');
    }

    /** Toko resmi yang aktif di koperasi yang sedang dibuka. */
    private static function storeOptions(): Collection
    {
        return Store::query()
            ->when(Filament::getTenant(), fn (Builder $query, Model $tenant) => $query->where('cooperative_id', $tenant->getKey()))
            ->where('is_official', true)
            ->where('is_active', true)
            ->pluck('name', 'id');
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

        $total = $collection->sum(function ($item) use ($type) {
            if ($type === 'in') {
                return round((float) ($item['unit_quantity'] ?? 0) * (float) ($item['unit_cost_price'] ?? 0), 2);
            }

            $quantity = (float) ($item['quantity'] ?? 0);
            $costPrice = (float) ($item['cost_price'] ?? 0);

            return $quantity * $costPrice;
        });

        $setTotal($total);
    }

    /**
     * Teks hasil konversi satuan beli ke satuan dasar, mis. "5 dus × 24 = 120 pcs · harga pokok Rp2.000/pcs · total Rp240.000".
     */
    public static function conversionPreview(mixed $productId, mixed $unitId, mixed $quantity, mixed $price): string
    {
        $quantity = (int) $quantity;
        if (! $productId || $quantity < 1) {
            return 'Isi jumlah dan harga beli untuk melihat hasil konversi.';
        }

        $product = Product::find($productId);
        $unit = $unitId ? ProductUnit::query()->where('product_id', $productId)->find($unitId) : null;
        $factor = max(1, (int) ($unit?->conversion_factor ?? 1));
        $baseUnit = $product?->unit ?? 'pcs';
        $label = $unit?->label ?? $baseUnit;
        $base = $quantity * $factor;
        $total = round($quantity * (float) $price, 2);
        $perBase = round($total / $base, 2);
        $rp = fn (float $value): string => 'Rp'.number_format($value, $value == floor($value) ? 0 : 2, ',', '.');

        $line = $factor > 1
            ? "{$quantity} {$label} × {$factor} = {$base} {$baseUnit}"
            : "{$base} {$baseUnit}";

        return "{$line} · harga pokok {$rp($perBase)}/{$baseUnit} · total {$rp($total)}";
    }
}
