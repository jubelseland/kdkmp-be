<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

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
                                            ->required()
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
                                            ->relationship('deliveryAddress', 'label', modifyQueryUsing: function ($query, $get) {
                                                $memberId = $get('member_id');
                                                if ($memberId) {
                                                    return $query->where('member_id', $memberId)->where('is_active', true);
                                                }
                                                return $query->whereRaw('1 = 0');
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->helperText('Pilih alamat tujuan untuk pengantaran')
                                            ->visible(fn($get) => $get('delivery_type') === 'delivery')
                                            ->required(fn($get) => $get('delivery_type') === 'delivery')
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
                                                    ->relationship('product', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->required()
                                                    ->live()
                                                    ->disableOptionWhen(function ($value, $get) {
                                                        $items = (array) ($get('../../orderDetails') ?? []);
                                                        $selected = collect($items)
                                                            ->pluck('product_id')
                                                            ->filter()
                                                            ->map(fn($v) => (int) $v)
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
                                                        $product = \App\Models\Product::query()->select('id', 'store_id', 'selling_price', 'name', 'sku')->find($state);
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
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $qty = (int) ($state ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                        // Recalculate overall summary
                                                        $items = (array) ($get('../../orderDetails') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            return $q * $p;
                                                        });
                                                        $delivery = (float) ($get('../../delivery_fee') ?? 0);
                                                        $admin = (float) ($get('../../admin_fee') ?? 0);
                                                        $discount = (float) ($get('../../discount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                                    })
                                                    ->columnSpan(1),

                                                TextInput::make('unit_price')
                                                    ->label('Harga Satuan')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->required()
                                                    ->readonly()
                                                    ->live()
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($state ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                        // Recalculate overall summary
                                                        $items = (array) ($get('../../orderDetails') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            return $q * $p;
                                                        });
                                                        $delivery = (float) ($get('../../delivery_fee') ?? 0);
                                                        $admin = (float) ($get('../../admin_fee') ?? 0);
                                                        $discount = (float) ($get('../../discount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                                    })
                                                    ->columnSpan(2),

                                                TextInput::make('subtotal')
                                                    ->label('Subtotal')
                                                    ->prefix('Rp')
                                                    ->dehydrated(true)
                                                    ->readOnly()
                                                    ->afterStateHydrated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                    })
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                        // Recalculate overall summary
                                                        $items = (array) ($get('../../orderDetails') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            return $q * $p;
                                                        });
                                                        $delivery = (float) ($get('../../delivery_fee') ?? 0);
                                                        $admin = (float) ($get('../../admin_fee') ?? 0);
                                                        $discount = (float) ($get('../../discount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal + $delivery + $admin - $discount));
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
                                                    ->readOnly()
                                                    ->dehydrated(true),

                                                TextInput::make('delivery_fee')
                                                    ->label('Ongkos Kirim')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $delivery = (float) ($state ?? 0);
                                                        $admin = (float) ($get('admin_fee') ?? 0);
                                                        $discount = (float) ($get('discount') ?? 0);
                                                        $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                                    }),

                                                TextInput::make('admin_fee')
                                                    ->label('Biaya Layanan')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $delivery = (float) ($get('delivery_fee') ?? 0);
                                                        $admin = (float) ($state ?? 0);
                                                        $discount = (float) ($get('discount') ?? 0);
                                                        $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                                    }),

                                                TextInput::make('discount')
                                                    ->label('Diskon')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $delivery = (float) ($get('delivery_fee') ?? 0);
                                                        $admin = (float) ($get('admin_fee') ?? 0);
                                                        $discount = (float) ($state ?? 0);
                                                        $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                                    }),
                                            ]),
                                    ]),

                                Section::make('Ringkasan')
                                    ->schema([
                                        TextInput::make('total_amount')
                                            ->label('Total Pembayaran')
                                            ->prefix('Rp')
                                            ->readOnly()
                                            ->dehydrated(true)
                                            ->afterStateHydrated(function (callable $set, callable $get) {
                                                // Calculate subtotal from repeater
                                                $items = (array) ($get('orderDetails') ?? []);
                                                $subtotal = collect($items)->sum(function ($item) {
                                                    $qty = (int) ($item['quantity'] ?? 0);
                                                    $price = (float) ($item['unit_price'] ?? 0);
                                                    return $qty * $price;
                                                });

                                                $delivery = (float) ($get('delivery_fee') ?? 0);
                                                $admin = (float) ($get('admin_fee') ?? 0);
                                                $discount = (float) ($get('discount') ?? 0);

                                                $set('subtotal', $subtotal);
                                                $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
                                            })
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (callable $set, callable $get) {
                                                $items = (array) ($get('orderDetails') ?? []);
                                                $subtotal = collect($items)->sum(function ($item) {
                                                    $qty = (int) ($item['quantity'] ?? 0);
                                                    $price = (float) ($item['unit_price'] ?? 0);
                                                    return $qty * $price;
                                                });

                                                $delivery = (float) ($get('delivery_fee') ?? 0);
                                                $admin = (float) ($get('admin_fee') ?? 0);
                                                $discount = (float) ($get('discount') ?? 0);

                                                $set('subtotal', $subtotal);
                                                $set('total_amount', max(0, $subtotal + $delivery + $admin - $discount));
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
}
