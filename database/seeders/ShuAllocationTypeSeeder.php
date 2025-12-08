<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\ShuAllocationType;
use Illuminate\Database\Seeder;

class ShuAllocationTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 9 kategori fixed alokasi SHU (default) - order 1-9
        $defaultTypes = [
            // Wajib (Mandatory)
            [
                'name' => 'Anggota Berjasa',
                'code' => 'jasa_usaha',
                'allocation_type' => 'wajib',
                'order' => 1,
                'chart_of_account_id' => ChartOfAccount::where('code', '2101')->first()?->id, // 2101 - Simpanan Sukarela Anggota
            ],
            [
                'name' => 'Anggota Penyimpan',
                'code' => 'jasa_modal',
                'allocation_type' => 'wajib',
                'order' => 2,
                'chart_of_account_id' => ChartOfAccount::where('code', '2101')->first()?->id, // 3101 - Simpanan Sukarela Anggota
            ],
            [
                'name' => 'Dana Cadangan Umum',
                'code' => 'cadangan_umum',
                'allocation_type' => 'wajib',
                'order' => 3,
                'chart_of_account_id' => ChartOfAccount::where('code', '3104')->first()?->id, // 3104 - Cadangan Umum
            ],
            [
                'name' => 'Dana Cadangan Resiko',
                'code' => 'cadangan_resiko',
                'allocation_type' => 'wajib',
                'order' => 4,
                'chart_of_account_id' => ChartOfAccount::where('code', '3105')->first()?->id, // 3105 - Cadangan Resiko
            ],
            [
                'name' => 'Dana Pengurus dan Pengawas',
                'code' => 'dana_pengurus',
                'allocation_type' => 'opsional',
                'order' => 5,
                'chart_of_account_id' => null, // Perlu akun khusus atau pakai 2114 - Dana-dana SHU lainnya
            ],
            [
                'name' => 'Dana Pendidikan',
                'code' => 'dana_pendidikan',
                'allocation_type' => 'wajib',
                'order' => 6,
                'chart_of_account_id' => ChartOfAccount::where('code', '2111')->first()?->id, // 2111 - Dana Pendidikan
            ],

            // Opsional (Optional)
            [
                'name' => 'Dana Sosial',
                'code' => 'dana_sosial',
                'allocation_type' => 'opsional',
                'order' => 7,
                'chart_of_account_id' => ChartOfAccount::where('code', '2112')->first()?->id, // 2112 - Dana Sosial
            ],
            [
                'name' => 'Dana Pembangunan Daerah Kerja',
                'code' => 'dana_pembangunan',
                'allocation_type' => 'opsional',
                'order' => 8,
                'chart_of_account_id' => ChartOfAccount::where('code', '2113')->first()?->id, // 2113 - Dana Pembangunan Daerah Kerja
            ],
            [
                'name' => 'Dana Kesejahteraan Karyawan',
                'code' => 'dana_karyawan',
                'allocation_type' => 'opsional',
                'order' => 9,
                'chart_of_account_id' => null, // Perlu akun khusus atau pakai 2114 - Dana-dana SHU lainnya
            ],
        ];

        foreach ($defaultTypes as $type) {
            ShuAllocationType::updateOrCreate(
                ['code' => $type['code']],
                $type
            );
        }
    }
}
