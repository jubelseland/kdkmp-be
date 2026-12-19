<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Models\Order;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Pesanan')
                    ->tabs([
                        // Tab 1: Informasi Pesanan
                        Tab::make('Informasi Pesanan')
                            ->icon('heroicon-o-shopping-cart')
                            ->schema([
                                Section::make('Detail Pesanan')
                                    ->description('Informasi utama pesanan')
                                    ->icon('heroicon-o-document-text')
                                    ->schema([
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('order_number')
                                                    ->label('Nomor Pesanan')
                                                    ->size('lg')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nomor pesanan disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),
                                                TextEntry::make('status')
                                                    ->label('Status Pesanan')
                                                    ->badge()
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'pending' => 'warning',
                                                        'confirmed' => 'info',
                                                        'processed' => 'info',
                                                        'on_delivery' => 'info',
                                                        'delivered' => 'success',
                                                        'completed' => 'success',
                                                        'cancelled' => 'danger',
                                                        default => 'gray',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'pending' => 'Pending',
                                                        'confirmed' => 'Dikonfirmasi',
                                                        'processed' => 'Diproses',
                                                        'on_delivery' => 'Dikirim',
                                                        'delivered' => 'Terkirim',
                                                        'completed' => 'Selesai',
                                                        'cancelled' => 'Dibatalkan',
                                                        default => $state,
                                                    })
                                                    ->icon(fn (string $state): string => match ($state) {
                                                        'pending' => 'heroicon-o-clock',
                                                        'confirmed' => 'heroicon-o-check-badge',
                                                        'processed' => 'heroicon-o-cog-6-tooth',
                                                        'on_delivery' => 'heroicon-o-truck',
                                                        'delivered' => 'heroicon-o-home-modern',
                                                        'completed' => 'heroicon-o-check-circle',
                                                        'cancelled' => 'heroicon-o-x-circle',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    }),
                                                TextEntry::make('delivery_type')
                                                    ->label('Tipe Pengiriman')
                                                    ->badge()
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'pickup' => 'warning',
                                                        'delivery' => 'info',
                                                        default => 'gray',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'pickup' => 'Ambil di Toko',
                                                        'delivery' => 'Antar',
                                                        default => $state,
                                                    })
                                                    ->icon(fn (string $state): string => match ($state) {
                                                        'pickup' => 'heroicon-o-shopping-bag',
                                                        'delivery' => 'heroicon-o-truck',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    }),
                                            ]),
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('subtotal')
                                                    ->label('Subtotal')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('gray')
                                                    ->icon('heroicon-o-calculator'),
                                                TextEntry::make('delivery_fee')
                                                    ->label('Ongkir')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->icon('heroicon-o-truck'),
                                                TextEntry::make('admin_fee')
                                                    ->label('Biaya Admin')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->icon('heroicon-o-banknotes'),
                                            ]),
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('discount')
                                                    ->label('Diskon')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->color('success')
                                                    ->icon('heroicon-o-tag'),
                                                TextEntry::make('total_amount')
                                                    ->label('Total Pembayaran')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->size('lg')
                                                    ->icon('heroicon-o-currency-dollar'),
                                                TextEntry::make('paymentMethod.name')
                                                    ->label('Metode Pembayaran')
                                                    ->badge()
                                                    ->color('info')
                                                    ->placeholder('Belum dipilih'),
                                            ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Pembayaran Gabungan')
                                    ->description('Pesanan dari satu checkout yang dibayar sekaligus')
                                    ->icon('heroicon-o-link')
                                    ->schema([
                                        TextEntry::make('checkout_order_numbers')
                                            ->label('Pesanan dalam Checkout')
                                            ->state(fn (Order $record): array => $record->checkoutSummary()['order_numbers'] ?? [])
                                            ->badge(),
                                        TextEntry::make('checkout_total')
                                            ->label('Total yang Dibayar')
                                            ->state(fn (Order $record): ?float => $record->checkoutSummary()['total_amount'] ?? null)
                                            ->money('IDR', decimalPlaces: 0)
                                            ->weight('bold'),
                                    ])
                                    ->columns(2)
                                    ->visible(fn (Order $record): bool => $record->checkoutSummary() !== null),

                                Section::make('Alamat Pengiriman')
                                    ->description('Alamat tujuan pengiriman')
                                    ->icon('heroicon-o-map-pin')
                                    ->schema([
                                        TextEntry::make('deliveryAddress.recipient_name')
                                            ->label('Nama Penerima')
                                            ->weight('bold')
                                            ->color('primary'),
                                        TextEntry::make('deliveryAddress.recipient_phone')
                                            ->label('No. HP Penerima')
                                            ->copyable()
                                            ->copyMessage('Nomor HP disalin!')
                                            ->icon('heroicon-o-phone'),
                                        TextEntry::make('deliveryAddress.full_address')
                                            ->label('Alamat Lengkap')
                                            ->columnSpanFull()
                                            ->placeholder('Tidak ada alamat')
                                            ->markdown()
                                            ->prose(),
                                    ])
                                    ->collapsible()
                                    ->visible(fn ($record) => $record->delivery_type === 'delivery'),
                            ]),

                        // Tab 2: Informasi Anggota
                        Tab::make('Informasi Anggota')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Section::make('Data Anggota')
                                    ->description('Informasi anggota pemesan')
                                    ->icon('heroicon-o-user-circle')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('customer_name')
                                                    ->label('Nama Pemesan')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nama anggota disalin!'),
                                                TextEntry::make('member.member_number')
                                                    ->placeholder('Pelanggan umum')
                                                    ->label('Nomor Anggota')
                                                    ->copyable()
                                                    ->copyMessage('Nomor anggota disalin!')
                                                    ->icon('heroicon-o-clipboard-document')
                                                    ->badge()
                                                    ->color('info'),
                                            ]),
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('customer_phone')
                                                    ->label('No. Telepon')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon disalin!')
                                                    ->icon('heroicon-o-phone'),
                                                TextEntry::make('customer_email')
                                                    ->state(fn ($record): ?string => $record->recipientUser()?->email)
                                                    ->label('Email')
                                                    ->copyable()
                                                    ->copyMessage('Email disalin!')
                                                    ->icon('heroicon-o-envelope')
                                                    ->url(fn ($record) => $record->recipientUser()?->email ? "mailto:{$record->recipientUser()->email}" : null)
                                                    ->placeholder('Tidak ada email'),
                                            ]),
                                    ])
                                    ->collapsible(),
                            ]),

                        // Tab 3: Item Pesanan
                        Tab::make('Item Pesanan')
                            ->icon('heroicon-o-shopping-bag')
                            ->schema([
                                Section::make('Daftar Produk')
                                    ->description('Produk yang dipesan')
                                    ->icon('heroicon-o-cube')
                                    ->schema([
                                        TextEntry::make('orderDetails_count')
                                            ->label('Jumlah Item')
                                            ->state(fn ($record) => $record->orderDetails()->count())
                                            ->badge()
                                            ->color('info')
                                            ->icon('heroicon-o-cube'),
                                        TextEntry::make('total_quantity')
                                            ->label('Total Kuantitas')
                                            ->state(fn ($record) => $record->orderDetails()->sum('quantity'))
                                            ->badge()
                                            ->color('primary')
                                            ->icon('heroicon-o-calculator'),
                                        TextEntry::make('total_weight')
                                            ->label('Total Berat')
                                            ->state(fn ($record) => $record->orderDetails()->with('product')->get()->sum(function ($detail) {
                                                $factor = max(1, (int) ($detail->conversion_factor ?? 1));

                                                return $detail->product ? $detail->product->weight * ($detail->quantity * $factor) : 0;
                                            }))
                                            ->suffix(' kg')
                                            ->badge()
                                            ->color('warning')
                                            ->icon('heroicon-o-scale'),
                                    ])
                                    ->collapsible(),

                                Section::make('Detail Produk')
                                    ->description('Informasi detail setiap produk')
                                    ->icon('heroicon-o-list-bullet')
                                    ->schema([
                                        TextEntry::make('order_details_summary')
                                            ->label('Ringkasan Produk')
                                            ->state(fn ($record) => $record->orderDetails()->with('product')->get()->map(function ($detail) {
                                                $productName = $detail->product ? $detail->product->name : $detail->product_name;
                                                $quantity = $detail->quantity;
                                                $unitLabel = $detail->unit_label ? " {$detail->unit_label}" : '';
                                                $price = 'Rp '.number_format($detail->unit_price, 0, ',', '.');
                                                $subtotal = 'Rp '.number_format($detail->subtotal, 0, ',', '.');

                                                return "• {$productName} x{$quantity}{$unitLabel} @{$price} = {$subtotal}";
                                            })->join("\n"))
                                            ->columnSpanFull()
                                            ->placeholder('Tidak ada item')
                                            ->markdown()
                                            ->prose(),
                                    ])
                                    ->collapsible(),
                            ]),

                        // Tab 4: Metode Pembayaran
                        Tab::make('Metode Pembayaran')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Section::make('Informasi Pembayaran')
                                    ->description('Detail metode dan bukti pembayaran')
                                    ->icon('heroicon-o-banknotes')
                                    ->schema([
                                        TextEntry::make('paymentMethod.name')
                                            ->label('Metode Pembayaran')
                                            ->badge()
                                            ->color('primary')
                                            ->icon('heroicon-o-credit-card')
                                            ->placeholder('Belum dipilih'),
                                        ImageEntry::make('transfer_proof')
                                            ->label('Bukti Transfer')
                                            ->disk('s3-proxy')
                                            ->visibility('public')
                                            ->imageWidth(222)
                                            ->imageHeight(222),
                                    ])->collapsible(),
                            ]),

                        // Tab 5: Timeline & Proses
                        Tab::make('Timeline & Proses')
                            ->icon('heroicon-o-calendar')
                            ->schema([
                                Section::make('Timeline Pesanan')
                                    ->description('Timeline proses pesanan')
                                    ->icon('heroicon-o-clock')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('order_date')
                                                    ->label('Tanggal Pesan')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days'),
                                                TextEntry::make('confirmation_date')
                                                    ->label('Tanggal Konfirmasi')
                                                    ->date('d F Y')
                                                    ->placeholder('Belum dikonfirmasi')
                                                    ->icon('heroicon-o-check-circle'),
                                            ]),
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('delivery_date')
                                                    ->label('Tanggal Pengiriman')
                                                    ->date('d F Y')
                                                    ->placeholder('Belum dikirim')
                                                    ->icon('heroicon-o-truck'),
                                                TextEntry::make('completed_date')
                                                    ->label('Tanggal Selesai')
                                                    ->date('d F Y')
                                                    ->placeholder('Belum selesai')
                                                    ->icon('heroicon-o-check-badge'),
                                            ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Catatan & Dokumen')
                                    ->description('Catatan dan dokumen pendukung')
                                    ->icon('heroicon-o-document-text')
                                    ->schema([
                                        TextEntry::make('order_notes')
                                            ->label('Catatan Pesanan')
                                            ->columnSpanFull()
                                            ->placeholder('Tidak ada catatan')
                                            ->markdown()
                                            ->prose(),
                                        TextEntry::make('cancellation_reason')
                                            ->label('Alasan Pembatalan')
                                            ->columnSpanFull()
                                            ->placeholder('Tidak ada alasan pembatalan')
                                            ->markdown()
                                            ->prose()
                                            ->visible(fn ($record) => $record->status === 'cancelled'),
                                    ])
                                    ->collapsible(),

                                Section::make('Informasi Sistem')
                                    ->description('Data sistem dan audit trail')
                                    ->icon('heroicon-o-cog')
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('processedBy.name')
                                                    ->label('Diproses Oleh')
                                                    ->placeholder('Belum diproses')
                                                    ->icon('heroicon-o-user'),
                                                TextEntry::make('created_at')
                                                    ->label('Dibuat')
                                                    ->dateTime('d F Y H:i')
                                                    ->icon('heroicon-o-calendar-days'),
                                            ]),
                                        Grid::make(2)
                                            ->schema([
                                                TextEntry::make('updated_at')
                                                    ->label('Diperbarui')
                                                    ->dateTime('d F Y H:i')
                                                    ->icon('heroicon-o-pencil'),
                                            ]),
                                    ])
                                    ->collapsible()
                                    ->collapsed(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
