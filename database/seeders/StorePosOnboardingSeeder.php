<?php

namespace Database\Seeders;

/**
 * Panduan "Toko & Kasir": dari data toko sampai penjualan pertama di kasir.
 */
class StorePosOnboardingSeeder extends CooperativeJourneySeeder
{
    public const FLOW_KEY_PREFIX = 'toko-kasir';

    protected function flowAttributes(): array
    {
        return [
            'title' => ['id' => 'Toko & Kasir'],
            'description' => ['id' => 'Siapkan toko, produk, dan stok, lalu catat penjualan pertama.'],
            'icon' => 'heroicon-o-building-storefront',
            'sort_order' => 2,
        ];
    }

    protected function steps(string $panelId): array
    {
        $route = fn (string $resource): string => $this->resourceRoute($panelId, $resource);

        return [
            [
                'key' => 'data-toko',
                'type' => 'task',
                'title' => ['id' => 'Buat data toko'],
                'description' => ['id' => 'Toko menampung produk, stok, dan penjualan kasir.'],
                'icon' => 'heroicon-o-building-storefront',
                'cta_label' => ['id' => 'Buat toko'],
                'cta_route' => $route('stores'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_stores',
                'is_required' => true,
            ],
            [
                'key' => 'kategori-produk',
                'type' => 'task',
                'title' => ['id' => 'Buat kategori produk'],
                'description' => ['id' => 'Kategori memudahkan mencari produk di kasir dan di aplikasi anggota.'],
                'icon' => 'heroicon-o-tag',
                'cta_label' => ['id' => 'Buat kategori'],
                'cta_route' => $route('product-categories'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_product_categories',
                'is_required' => true,
            ],
            [
                'key' => 'produk-pertama',
                'type' => 'task',
                'title' => ['id' => 'Tambahkan produk'],
                'description' => ['id' => 'Lengkapi harga, satuan, dan foto agar siap dijual.'],
                'icon' => 'heroicon-o-cube',
                'cta_label' => ['id' => 'Tambah produk'],
                'cta_route' => $route('products'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_active_products',
                'is_required' => true,
            ],
            [
                'key' => 'stok-masuk',
                'type' => 'task',
                'title' => ['id' => 'Catat stok masuk'],
                'description' => ['id' => 'Produk baru bisa dijual setelah stoknya tercatat.'],
                'icon' => 'heroicon-o-archive-box-arrow-down',
                'cta_label' => ['id' => 'Catat stok'],
                'cta_route' => $route('inventories'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_stock_in',
                'is_required' => true,
            ],
            [
                'key' => 'penjualan-kasir',
                'type' => 'task',
                'title' => ['id' => 'Selesaikan penjualan pertama di kasir'],
                'description' => ['id' => 'Pilih produk, terima pembayaran, dan stok berkurang otomatis.'],
                'icon' => 'heroicon-o-calculator',
                'cta_label' => ['id' => 'Buka kasir'],
                'cta_route' => "filament.{$panelId}.pages.pos",
                'completion_mode' => 'condition',
                'condition_key' => 'has_completed_pos_sale',
                'is_required' => true,
            ],
            [
                'key' => 'ongkos-kirim',
                'type' => 'task',
                'title' => ['id' => 'Atur ongkos kirim'],
                'description' => ['id' => 'Diperlukan bila anggota memesan lewat aplikasi dan barang diantar kurir.'],
                'icon' => 'heroicon-o-truck',
                'cta_label' => ['id' => 'Atur ongkir'],
                'cta_route' => $route('delivery-settings'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_active_delivery_setting',
                'is_required' => false,
            ],
            [
                'key' => 'kenali-pesanan-online',
                'type' => 'tour',
                'title' => ['id' => 'Kenali pesanan online'],
                'description' => ['id' => 'Pesanan dari aplikasi anggota masuk ke sini untuk diproses.'],
                'icon' => 'heroicon-o-shopping-bag',
                'completion_mode' => 'manual',
                'is_required' => false,
                'tour_steps' => [
                    [
                        'route' => $route('orders'),
                        'target' => 'part:table',
                        'title' => ['id' => 'Pesanan online'],
                        'body' => ['id' => 'Pesanan dari aplikasi anggota muncul di sini. Proses, kirim, lalu selesaikan.'],
                        'placement' => 'auto',
                    ],
                    [
                        'route' => $route('orders'),
                        'target' => 'part:search',
                        'title' => ['id' => 'Cari pesanan'],
                        'body' => ['id' => 'Cari berdasarkan nomor pesanan atau nama anggota.'],
                        'placement' => 'bottom',
                    ],
                ],
            ],
        ];
    }
}
