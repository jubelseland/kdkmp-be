<?php

namespace App\Filament\Resources\PosTransactions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;

class PosTransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make()
                    ->skippable()
                    ->steps([
                        Step::make('Informasi Transaksi')
                            ->icon('heroicon-o-receipt-refund')
                            ->schema([
                                Section::make('Detail Utama')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('transaction_number')
                                                    ->label('No. Transaksi')
                                                    ->required()
                                                    ->readOnly(fn ($record) => filled($record)),

                                                DatePicker::make('transaction_date')
                                                    ->label('Tanggal Transaksi')
                                                    ->required(),
                                            ]),

                                        Grid::make(3)
                                            ->schema([
                                                Select::make('store_id')
                                                    ->label('Toko')
                                                    ->relationship('store', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->required(),

                                                Select::make('cooperative_id')
                                                    ->label('Koperasi')
                                                    ->relationship('cooperative', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->required(),

                                                Select::make('cashier_id')
                                                    ->label('Kasir')
                                                    ->relationship('cashier', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->required(),
                                            ]),

                                        Grid::make(2)
                                            ->schema([
                                                Select::make('member_id')
                                                    ->label('Anggota (opsional)')
                                                    ->relationship('member', 'full_name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->helperText('Kosongkan jika pelanggan umum.'),

                                                TextInput::make('customer_name')
                                                    ->label('Nama Pelanggan')
                                                    ->placeholder('Pelanggan umum'),
                                            ]),

                                        ToggleButtons::make('status')
                                            ->label('Status')
                                            ->options([
                                                'completed' => 'Selesai',
                                                'cancelled' => 'Dibatalkan',
                                                'refunded' => 'Dikembalikan',
                                            ])
                                            ->icons([
                                                'completed' => 'heroicon-o-check-badge',
                                                'cancelled' => 'heroicon-o-x-circle',
                                                'refunded' => 'heroicon-o-arrow-uturn-left',
                                            ])
                                            ->colors([
                                                'completed' => 'success',
                                                'cancelled' => 'danger',
                                                'refunded' => 'warning',
                                            ])
                                            ->inline()
                                            ->default('completed'),

                                        Textarea::make('notes')
                                            ->label('Catatan')
                                            ->placeholder('Catatan tambahan untuk transaksi (opsional)')
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Step::make('Item Transaksi')
                            ->icon('heroicon-o-shopping-cart')
                            ->schema([
                                Section::make('Daftar Item')
                                    ->schema([
                                        Repeater::make('details')
                                            ->label('Item')
                                            ->relationship('details')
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
                                                    ->afterStateUpdated(function ($state, callable $set) {
                                                        if (! empty($state)) {
                                                            $product = \App\Models\Product::query()->select('id', 'store_id', 'name', 'sku', 'selling_price')->find($state);
                                                            if ($product) {
                                                                $set('unit_price', $product->selling_price);
                                                                $set('product_name', $product->name);
                                                                $set('sku', $product->sku);
                                                            }
                                                        }
                                                    })
                                                    ->columnSpan(6),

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
                                                        $items = (array) ($get('../../details') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            return $q * $p;
                                                        });
                                                        $tax = (float) ($get('../../tax_amount') ?? 0);
                                                        $discountAmount = (float) ($get('../../discount_amount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal - $discountAmount + $tax));
                                                    })
                                                    ->columnSpan(2),

                                                TextInput::make('unit_price')
                                                    ->label('Harga Satuan')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($state ?? 0);
                                                        $set('subtotal', $qty * $price);
                                                        // Recalculate overall summary
                                                        $items = (array) ($get('../../details') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            return $q * $p;
                                                        });
                                                        $tax = (float) ($get('../../tax_amount') ?? 0);
                                                        $discountAmount = (float) ($get('../../discount_amount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal - $discountAmount + $tax));
                                                    })
                                                    ->columnSpan(2),

                                                TextInput::make('discount_per_item')
                                                    ->label('Diskon/Item')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $discount = (float) ($state ?? 0);
                                                        $set('subtotal', max(0, ($qty * $price) - $discount));
                                                        // Recalculate overall summary
                                                        $items = (array) ($get('../../details') ?? []);
                                                        $subtotal = collect($items)->sum(function ($item) {
                                                            $q = (int) ($item['quantity'] ?? 0);
                                                            $p = (float) ($item['unit_price'] ?? 0);
                                                            $d = (float) ($item['discount_per_item'] ?? 0);
                                                            return $q * $p - $d;
                                                        });
                                                        $tax = (float) ($get('../../tax_amount') ?? 0);
                                                        $discountAmount = (float) ($get('../../discount_amount') ?? 0);
                                                        $set('../../subtotal', $subtotal);
                                                        $set('../../total_amount', max(0, $subtotal - $discountAmount + $tax));
                                                    })
                                                    ->columnSpan(2),

                                                TextInput::make('subtotal')
                                                    ->label('Subtotal')
                                                    ->prefix('Rp')
                                                    ->readOnly()
                                                    ->dehydrated(true)
                                                    ->afterStateHydrated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $discount = (float) ($get('discount_per_item') ?? 0);
                                                        $set('subtotal', max(0, ($qty * $price) - $discount));
                                                    })
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function (callable $set, callable $get) {
                                                        $qty = (int) ($get('quantity') ?? 0);
                                                        $price = (float) ($get('unit_price') ?? 0);
                                                        $discount = (float) ($get('discount_per_item') ?? 0);
                                                        $set('subtotal', max(0, ($qty * $price) - $discount));
                                                    })
                                                    ->columnSpan(2),

                                                Textarea::make('notes')
                                                    ->label('Catatan Item')
                                                    ->placeholder('Opsional')
                                                    ->columnSpanFull(),

                                                // Hidden snapshots
                                                TextInput::make('product_name')->hidden(),
                                                TextInput::make('sku')->hidden(),
                                            ])
                                            ->afterStateUpdated(function (callable $set, callable $get) {
                                                $items = (array) ($get('details') ?? []);
                                                $subtotal = collect($items)->sum(function ($item) {
                                                    $qty = (int) ($item['quantity'] ?? 0);
                                                    $price = (float) ($item['unit_price'] ?? 0);
                                                    $discount = (float) ($item['discount_per_item'] ?? 0);
                                                    return max(0, ($qty * $price) - $discount);
                                                });
                                                $tax = (float) ($get('../../tax_amount') ?? 0);
                                                $discountAmount = (float) ($get('../../discount_amount') ?? 0);
                                                $set('../../subtotal', $subtotal);
                                                $set('../../total_amount', max(0, $subtotal - $discountAmount + $tax));
                                            }),
                                    ]),
                            ]),

                        Step::make('Rincian Pembayaran')
                            ->icon('heroicon-o-newspaper')
                            ->schema([
                                Section::make('Biaya')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('subtotal')
                                                    ->label('Subtotal Transaksi')
                                                    ->prefix('Rp')
                                                    ->readOnly()
                                                    ->dehydrated(true),

                                                TextInput::make('tax_amount')
                                                    ->label('Pajak')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $discountAmount = (float) ($get('discount_amount') ?? 0);
                                                        $tax = (float) ($state ?? 0);
                                                        $set('total_amount', max(0, $subtotal - $discountAmount + $tax));
                                                    }),

                                                TextInput::make('discount_percentage')
                                                    ->label('Diskon (%)')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $percentage = (float) ($state ?? 0);
                                                        $amount = max(0, $subtotal * ($percentage / 100));
                                                        $set('discount_amount', $amount);
                                                        $tax = (float) ($get('tax_amount') ?? 0);
                                                        $set('total_amount', max(0, $subtotal - $amount + $tax));
                                                    }),

                                                TextInput::make('discount_amount')
                                                    ->label('Diskon (Rp)')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $subtotal = (float) ($get('subtotal') ?? 0);
                                                        $amount = (float) ($state ?? 0);
                                                        $tax = (float) ($get('tax_amount') ?? 0);
                                                        $set('total_amount', max(0, $subtotal - $amount + $tax));
                                                    }),
                                            ]),
                                    ]),

                                Section::make('Ringkasan Pembayaran')
                                    ->schema([
                                        TextInput::make('total_amount')
                                            ->label('Total')
                                            ->prefix('Rp')
                                            ->readOnly()
                                            ->dehydrated(true)
                                            ->afterStateHydrated(function (callable $set, callable $get) {
                                                $items = (array) ($get('details') ?? []);
                                                $subtotal = collect($items)->sum(function ($item) {
                                                    $qty = (int) ($item['quantity'] ?? 0);
                                                    $price = (float) ($item['unit_price'] ?? 0);
                                                    $discount = (float) ($item['discount_per_item'] ?? 0);
                                                    return max(0, ($qty * $price) - $discount);
                                                });
                                                $tax = (float) ($get('tax_amount') ?? 0);
                                                $discountAmount = (float) ($get('discount_amount') ?? 0);
                                                $set('subtotal', $subtotal);
                                                $set('total_amount', max(0, $subtotal - $discountAmount + $tax));
                                            })
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (callable $set, callable $get) {
                                                $items = (array) ($get('details') ?? []);
                                                $subtotal = collect($items)->sum(function ($item) {
                                                    $qty = (int) ($item['quantity'] ?? 0);
                                                    $price = (float) ($item['unit_price'] ?? 0);
                                                    $discount = (float) ($item['discount_per_item'] ?? 0);
                                                    return max(0, ($qty * $price) - $discount);
                                                });
                                                $tax = (float) ($get('tax_amount') ?? 0);
                                                $discountAmount = (float) ($get('discount_amount') ?? 0);
                                                $set('subtotal', $subtotal);
                                                $set('total_amount', max(0, $subtotal - $discountAmount + $tax));
                                            }),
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
                                            ->required()
                                            ->columnSpanFull(),

                                        Grid::make(2)
                                            ->schema([
                                                TextInput::make('cash_received')
                                                    ->label('Tunai Diterima')
                                                    ->prefix('Rp')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                        $total = (float) ($get('total_amount') ?? 0);
                                                        $cash = (float) ($state ?? 0);
                                                        $set('change_amount', max(0, $cash - $total));
                                                    }),

                                                TextInput::make('change_amount')
                                                    ->label('Kembalian')
                                                    ->prefix('Rp')
                                                    ->readOnly()
                                                    ->dehydrated(true),
                                            ]),

                                    ]),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
