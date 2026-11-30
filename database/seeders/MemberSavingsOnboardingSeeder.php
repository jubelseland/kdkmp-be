<?php

namespace Database\Seeders;

/**
 * Panduan "Anggota & Simpanan": dari rekening simpanan pertama sampai laporan simpanan.
 * Dilanjutkan setelah anggota pertama terdaftar di panduan Persiapan Koperasi.
 */
class MemberSavingsOnboardingSeeder extends CooperativeJourneySeeder
{
    public const FLOW_KEY_PREFIX = 'anggota-simpanan';

    protected function flowAttributes(): array
    {
        return [
            'title' => ['id' => 'Anggota & Simpanan'],
            'description' => ['id' => 'Kelola rekening, setoran, dan tagihan simpanan anggota.'],
            'icon' => 'heroicon-o-banknotes',
            'sort_order' => 1,
        ];
    }

    protected function steps(string $panelId): array
    {
        $route = fn (string $resource): string => $this->resourceRoute($panelId, $resource);

        return [
            [
                'key' => 'rekening-simpanan',
                'type' => 'task',
                'title' => ['id' => 'Buka rekening simpanan anggota'],
                'description' => ['id' => 'Setiap anggota punya rekening per jenis simpanan untuk menampung saldonya.'],
                'icon' => 'heroicon-o-wallet',
                'cta_label' => ['id' => 'Buka rekening'],
                'cta_route' => $route('saving-accounts'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_saving_accounts',
                'is_required' => true,
            ],
            [
                'key' => 'setoran-simpanan',
                'type' => 'task',
                'title' => ['id' => 'Catat dan konfirmasi setoran simpanan'],
                'description' => ['id' => 'Setoran pokok, wajib, atau sukarela baru menambah saldo setelah dikonfirmasi.'],
                'icon' => 'heroicon-o-arrow-down-tray',
                'cta_label' => ['id' => 'Catat setoran'],
                'cta_route' => $route('saving-transactions'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_confirmed_saving_deposit',
                'is_required' => true,
            ],
            [
                'key' => 'tagihan-bulanan',
                'type' => 'task',
                'title' => ['id' => 'Buat tagihan simpanan bulanan'],
                'description' => ['id' => 'Tagihan simpanan wajib dibuat sekaligus untuk semua anggota aktif per bulan.'],
                'icon' => 'heroicon-o-calendar-days',
                'cta_label' => ['id' => 'Buat tagihan'],
                'cta_route' => $route('saving-obligations'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_monthly_obligations',
                'visibility_condition' => 'has_monthly_saving_types',
                'is_required' => true,
            ],
            [
                'key' => 'pembayaran-tagihan',
                'type' => 'task',
                'title' => ['id' => 'Konfirmasi pembayaran tagihan'],
                'description' => ['id' => 'Tagihan baru lunas setelah pembayarannya dikonfirmasi pengurus.'],
                'icon' => 'heroicon-o-check-badge',
                'cta_label' => ['id' => 'Lihat tagihan'],
                'cta_route' => $route('saving-obligations'),
                'completion_mode' => 'condition',
                'condition_key' => 'has_paid_obligation',
                'visibility_condition' => 'has_monthly_saving_types',
                'is_required' => true,
            ],
            [
                'key' => 'kenali-penarikan',
                'type' => 'tour',
                'title' => ['id' => 'Kenali permintaan penarikan'],
                'description' => ['id' => 'Permintaan penarikan dari anggota masuk ke sini untuk disetujui.'],
                'icon' => 'heroicon-o-arrow-up-tray',
                'completion_mode' => 'manual',
                'is_required' => false,
                'tour_steps' => [
                    [
                        'route' => $route('saving-withdrawals'),
                        'target' => 'part:table',
                        'title' => ['id' => 'Permintaan penarikan'],
                        'body' => ['id' => 'Anggota mengajukan penarikan dari aplikasi. Periksa saldo, lalu setujui atau tolak di sini.'],
                        'placement' => 'auto',
                    ],
                    [
                        'route' => $route('saving-withdrawals'),
                        'target' => 'part:search',
                        'title' => ['id' => 'Cari permintaan'],
                        'body' => ['id' => 'Cari berdasarkan nama anggota atau nomor rekening.'],
                        'placement' => 'bottom',
                    ],
                ],
            ],
            [
                'key' => 'laporan-simpanan',
                'type' => 'task',
                'title' => ['id' => 'Buka laporan simpanan'],
                'description' => ['id' => 'Rekap saldo simpanan per anggota, bisa diekspor ke Excel.'],
                'icon' => 'heroicon-o-document-chart-bar',
                'cta_label' => ['id' => 'Buka laporan'],
                'cta_route' => "filament.{$panelId}.pages.saving-report",
                'completion_mode' => 'visit',
                'visit_url' => "/{$panelId}/*/saving-report*",
                'is_required' => false,
            ],
        ];
    }
}
