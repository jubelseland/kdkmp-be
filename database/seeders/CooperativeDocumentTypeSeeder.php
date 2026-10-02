<?php

namespace Database\Seeders;

use App\Models\CooperativeDocumentType;
use Illuminate\Database\Seeder;

class CooperativeDocumentTypeSeeder extends Seeder
{
    /**
     * Starter list — ASUMSI KERJA, daftar resmi belum dikunci dinas
     * (lihat docs/product/portal-pimpinan.md, "Keputusan yang masih perlu dikunci" poin 5).
     * Bisa diubah/ditambah lewat panel dinas tanpa perlu deploy.
     */
    public function run(): void
    {
        $types = [
            ['code' => 'nib', 'name' => 'NIB (Nomor Induk Berusaha)', 'sort_order' => 1],
            ['code' => 'sk_badan_hukum', 'name' => 'SK Pengesahan Badan Hukum', 'sort_order' => 2],
            ['code' => 'ad', 'name' => 'Anggaran Dasar (AD)', 'sort_order' => 3],
            ['code' => 'art', 'name' => 'Anggaran Rumah Tangga (ART)', 'sort_order' => 4],
            ['code' => 'rat', 'name' => 'Berita Acara RAT Terakhir', 'sort_order' => 5],
            ['code' => 'laporan_keuangan', 'name' => 'Laporan Keuangan Terakhir', 'sort_order' => 6],
        ];

        foreach ($types as $type) {
            CooperativeDocumentType::query()->firstOrCreate(
                ['code' => $type['code']],
                ['name' => $type['name'], 'sort_order' => $type['sort_order'], 'is_required' => true],
            );
        }
    }
}
