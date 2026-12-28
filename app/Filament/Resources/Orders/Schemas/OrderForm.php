<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Models\Product;
use App\Support\CurrencyInputHelper;
use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make()
                    ->skippable()
                    ->steps([
                        Step::make('Pemesan & Pengiriman')
                            ->icon('heroicon-o-truck')
                            ->schema([
                                Section::make('Data Pemesan')
                                    ->schema([
                                        Select::make('member_id')
                                            ->label('Anggota')
                                            ->relationship('member', 'full_name')
                                            ->searchable()
                                            ->preload()
                                            // Pesanan pelanggan umum dari aplikasi tidak punya anggota.
                                            ->required(fn (string $operation): bool => $operation === 'create')
                                            ->placeholder('Pelanggan umum')
                                            ->live(),

                                        ToggleButtons::make('delivery_type')
                                            ->label('Tipe Pengiriman')
                                            ->options([
                                                'pickup' => 'Ambil di Toko',
                                                'delivery' => 'Antar ke Alamat',
                                            ])
                                            ->icons([
                                                'pickup' => 'heroicon-o-hand-thumb-up',
                                                'delivery' => 'heroicon-o-truck',
                                            ])
                                            ->colors([
                                                'pickup' => 'gray',
                                                'delivery' => 'primary',
                                            ])
                                            ->inline()
                                            ->default('delivery')
                                            ->required()
                                            ->live(),

                                        Select::make('delivery_address_id')
                                            ->label('Alamat Pengiriman')
                                            ->relationship('deliveryAddress', 'label', modifyQueryUsing: function ($query, $get, $record) {
                                                $memberId = $get('member_id');
                                                if ($memberId) {
                                                    return $query->where('member_id', $memberId)->where('is_active', true);
                                                }

                                                if ($record?->user_id) {
                                                    return $query->where('user_id', $record->user_id);
                                                }

                                                return $query->whereRaw('1 = 0');
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->helperText('Pilih alamat tujuan untuk pengantaran')
                                            ->visible(fn ($get) => $get('delivery_type') === 'delivery')
                                            ->required(fn ($get) => $get('delivery_type') === 'delivery')
                                            ->live(),
                                    ]),
                            ]),

                        Step::make('Item Pesanan')
                            ->icon('heroicon-o-shopping-cart')
                            ->schema([
                                Section::make('Produk dipesan')
                                    ->schema([
                                        Repeater::make('orderDetails')
                                            ->label('Daftar Item')
                                            ->relationship('orderDetails')
                                            ->defaultItems(1)
                                            ->reorderable()
                                            ->addActionLabel('Tambah Item')
                                            ->columns(12)
                                            ->schema([
                                                Select::make('product_id')
                                                    ->label('Produk')
                                                    ->relationship('product', 'name', modifyQueryUsing: fn ($query) => $query->ownGoods())
                                                    ->searchable()
                                                    ->preload()
                                                    ->required()
                                                    ->live()
                                                    ->disableOptionWhen(function ($value, $get) {
                                                        $items = (array) ($get('../../orderDetails') ?? []);
                                                        $selected = collect($items)
                                                            ->pluck('product_id')
                                                            ->filter()
                                                            ->map(fn ($v) => (int) $v)
                                                            ->unique()
                                                            ->values()
                                                            ->all();

                                                        $current = (int) ($get('product_id') ?? 0);
                                                        if ($current) {
                                                            $selected = array_values(array_diff($selected, [$current]));
                                                        }

                                                        return in_array((int) $value, $selected, true);
                                                    })
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        // Auto set store_id and unit_price from product
                                                        $product = Product::query()->select('id', 'store_id', 'selling_price', 'name', 'sku')->find($state);
                                                        if ($product) {
                                                            $set('store_id', $product->store_id);
                                                            $set('unit_price', $product->selling_price);
                                                            $set('product_name', $product->name);
                                                            $set('product_sku', $product->sku);
                                                            // Recalculate subtotal using current quantity
                                                            $qty = (int) ($get('quantity') ?? 1);
                                                            $set('subtotal', $qty * (float) $product->selling_price);
                                                        }
                                                    })
                                                    ->columnSpan(7),

                                                TextInput::make('quantity')
                                                    ->label('Qty')
                                                    ->numeric()
                                                    ->default(1)
                                                    ->minValue(1)
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $price = self::parseAmount($get('unit_price'));
                                                        $qty = (int) ($state ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                        self::recalculateOrderTotals($set, $get);
                                                    })
                                                    ->columnSpan(1),

                                                TextInput::make('unit_price')
                                                    ->label('Harga Satuan')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->required()
                                                    ->readonly()
                                                    ->live()
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = self::parseAmount($state);
                                                        $set('subtotal', $qty * $price);
                                                        self::recalculateOrderTotals($set, $get);
                                                    })
                                                    ->columnSpan(2),

                                                TextInput::make('subtotal')
                                                    ->label('Subtotal')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->dehydrated(true)
                                                    ->readOnly()
                                                    ->afterStateHydrated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = self::parseAmount($get('unit_price'));
                                                        $set('subtotal', $qty * $price);
                                                    })
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = self::parseAmount($get('unit_price'));
                                                        $set('subtotal', $qty * $price);
                                                        self::recalculateOrderTotals($set, $get);
                                                    })
                                                    ->columnSpan(2),

                                                Textarea::make('notes')
                                                    ->label('Catatan Item')
                                                    ->columnSpanFull()
                                                    ->maxLength(255)
                                                    ->placeholder('Catatan khusus untuk item ini (opsional)'),

                                                // Hidden/snapshots
                                                TextInput::make('store_id')->hidden(),
                                                TextInput::make('product_name')->hidden(),
                                                TextInput::make('product_sku')->hidden(),
                                            ]),
                                    ]),
                            ]),

                        Step::make('Rincian Pembayaran')
                            ->icon('heroicon-o-newspaper')
                            ->schema([
                                Section::make('Biaya & Diskon')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('subtotal')
                                                    ->label('Subtotal Pesanan')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->readOnly()
                                                    ->dehydrated(true),

                                                TextInput::make('delivery_fee')
                                                    ->label('Ongkos Kirim')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        self::updateTotalAmount($set, $get, delivery: self::parseAmount($state));
                                                    }),

                                                TextInput::make('admin_fee')
                                                    ->label('Biaya Layanan')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        self::updateTotalAmount($set, $get, admin: self::parseAmount($state));
                                                    }),

                                                TextInput::make('discount')
                                                    ->label('Diskon')
                                                    ->prefix('Rp')
                                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        self::updateTotalAmount($set, $get, discount: self::parseAmount($state));
                                                    }),
                                            ]),
                                    ]),

                                Section::make('Ringkasan')
                                    ->schema([
                                        TextInput::make('total_amount')
                                            ->label('Total Pembayaran')
                                            ->prefix('Rp')
                                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                            ->readOnly()
                                            ->dehydrated(true)
                                            ->afterStateHydrated(function (callable $set, callable $get) {
                                                self::updateTotalAmount($set, $get);
                                            })
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (callable $set, callable $get) {
                                                self::updateTotalAmount($set, $get);
                                            }),

                                        RichEditor::make('order_notes')
                                            ->label('Catatan Pesanan')
                                            ->placeholder('Catatan untuk pesanan ini (opsional)')
                                            ->maxLength(500)
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Step::make('Metode Pembayaran')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Section::make('Pembayaran')
                                    ->schema([
                                        Select::make('payment_method_id')
                                            ->label('Metode Pembayaran')
                                            ->relationship('paymentMethod', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->placeholder('Pilih metode pembayaran')
                                            ->columnSpanFull(),

                                        FileUpload::make('transfer_proof')
                                            ->label('Bukti Transfer')
                                            ->image()
                                            ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
                                            ->directory('orders/transfer_proof')
                                            ->disk('s3-proxy')
                                            ->visibility('public')
                                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                            ->helperText('Opsional, upload bukti pembayaran jika diperlukan')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    private static function parseAmount(mixed $value): float
    {
        return CurrencyInputHelper::parseRupiah($value);
    }

    /**
     * @param  array<string, float|null>  $overrides
     */
    private static function updateTotalAmount(callable $set, callable $get, array $overrides = []): void
    {
        $items = (array) ($get('orderDetails') ?? []);
        $subtotal = collect($items)->sum(function ($item) {
            $qty = (int) ($item['quantity'] ?? 0);
            $price = self::parseAmount($item['unit_price'] ?? 0);

            return $qty * $price;
        });

        $delivery = $overrides['delivery'] ?? self::parseAmount($get('delivery_fee'));
        $admin = $overrides['admin'] ?? self::parseAmount($get('admin_fee'));
        $discount = $overrides['discount'] ?? self::parseAmount($get('discount'));

        $set('subtotal', $subtotal);
        $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
    }

    private static function recalculateOrderTotals(callable $set, callable $get): void
    {
        $items = (array) ($get('../../orderDetails') ?? []);
        $subtotal = collect($items)->sum(function ($item) {
            $qty = (int) ($item['quantity'] ?? 0);
            $price = self::parseAmount($item['unit_price'] ?? 0);

            return $qty * $price;
        });

        $delivery = self::parseAmount($get('../../delivery_fee'));
        $admin = self::parseAmount($get('../../admin_fee'));
        $discount = self::parseAmount($get('../../discount'));

        $set('../../subtotal', $subtotal);
        $set('../../total_amount', max(0, $subtotal + $delivery + $admin - $discount));
    }
}
