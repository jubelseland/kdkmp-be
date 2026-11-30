<?php

namespace Database\Seeders;

/**
 * Panduan "Persiapan Koperasi": langkah awal agar koperasi siap dipakai.
 */
class CooperativeOnboardingSeeder extends CooperativeJourneySeeder
{
    public const FLOW_KEY_PREFIX = 'persiapan-koperasi';

    protected function flowAttributes(): array
    {
        return [
            'title' => ['id' => 'Persiapan Koperasi'],
            'description' => ['id' => 'Langkah awal agar koperasi siap mencatat transaksi harian.'],
            'icon' => 'heroicon-o-rocket-launch',
            'sort_order' => 0,
        ];
    }

    protected function steps(string $panelId): array
    {
        $route = fn (string $resource): string => $this->resourceRoute($panelId, $resource);

        return [
            [
                'key' => 'profil-koperasi',
                'type' => 'task',
                'title' => ['id' => 'Lengkapi profil koperasi'],
                'description' => ['id' => 'Nomor badan hukum, alamat, telepon, dan logo tampil di laporan dan kuitansi.'],
                'icon' => 'heroicon-o-building-office-2',
                'cta_label' => ['id' => 'Buka profil'],
                'cta_route' => $route('cooperatives'),
                'completion_mode' => 'condition',
                'condition_key' => 'cooperative_profile_complete',
                'is_required' => true,
            ],
            [
                'key' => 'jenis-simpanan',
                'type' => 'task',
                'title' => ['id' => 'Atur jenis simpanan'],
                'description' => ['id' => 'Simpanan pokok, wajib, dan sukarela beserta nominalnya.'],
                'icon' => 'heroicon-o-banknotes',
                'cta_label' => ['id' => 'Atur simpanan'],
                'cta_route' => $route('saving-types'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_saving_types',
                'is_required' => true,
            ],
            [
                'key' => 'metode-pembayaran',
                'type' => 'task',
                'title' => ['id' => 'Atur metode pembayaran'],
                'description' => ['id' => 'Kas, transfer bank, atau QRIS yang diterima koperasi.'],
                'icon' => 'heroicon-o-credit-card',
                'cta_label' => ['id' => 'Atur pembayaran'],
                'cta_route' => $route('payment-methods'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_payment_methods',
                'is_required' => true,
            ],
            [
                'key' => 'kenali-kode-akun',
                'type' => 'tour',
                'title' => ['id' => 'Kenali daftar kode akun'],
                'description' => ['id' => 'Semua transaksi dicatat ke kode akun ini. Lihat panduan singkatnya.'],
                'icon' => 'heroicon-o-list-bullet',
                'completion_mode' => 'manual',
                'is_required' => false,
                'tour_steps' => [
                    [
                        'route' => $route('chart-of-accounts'),
                        'target' => 'part:table',
                        'title' => ['id' => 'Daftar kode akun'],
                        'body' => ['id' => 'Setiap transaksi simpanan, pinjaman, dan penjualan dicatat ke akun-akun ini secara otomatis.'],
                        'placement' => 'auto',
                    ],
                    [
                        'route' => $route('chart-of-accounts'),
                        'target' => 'part:search',
                        'title' => ['id' => 'Cari akun'],
                        'body' => ['id' => 'Ketik kode atau nama akun untuk menemukannya dengan cepat.'],
                        'placement' => 'bottom',
                    ],
                ],
            ],
            [
                'key' => 'saldo-awal',
                'type' => 'task',
                'title' => ['id' => 'Catat saldo awal'],
                'description' => ['id' => 'Masukkan saldo akun per tanggal mulai memakai aplikasi agar neraca seimbang.'],
                'icon' => 'heroicon-o-scale',
                'cta_label' => ['id' => 'Buka jurnal'],
                'cta_route' => $route('journal-entries'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_opening_balance',
                'is_required' => true,
            ],
            [
                'key' => 'pengguna-koperasi',
                'type' => 'task',
                'title' => ['id' => 'Tambahkan pengurus atau kasir'],
                'description' => ['id' => 'Beri akses kepada rekan kerja sesuai perannya.'],
                'icon' => 'heroicon-o-user-group',
                'cta_label' => ['id' => 'Kelola pengguna'],
                'cta_route' => $route('users'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_staff_users',
                'is_required' => false,
            ],
            [
                'key' => 'anggota-pertama',
                'type' => 'task',
                'title' => ['id' => 'Daftarkan anggota pertama'],
                'description' => ['id' => 'Anggota diperlukan sebelum mencatat simpanan dan pinjaman.'],
                'icon' => 'heroicon-o-users',
                'cta_label' => ['id' => 'Tambah anggota'],
                'cta_route' => $route('members'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_members',
                'is_required' => true,
            ],
        ];
    }
}
