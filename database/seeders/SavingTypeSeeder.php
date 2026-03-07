<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\SavingType;
use App\Models\Cooperative;

class SavingTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ambil cooperative pertama (asumsi ada 1 cooperative)
        $cooperative = Cooperative::first();

        if (!$cooperative) {
            $this->command->error('Tidak ada cooperative yang ditemukan. Jalankan CooperativeSeeder terlebih dahulu.');
            return;
        }

        $savingTypes = [
            [
                'cooperative_id' => $cooperative->id,
                'name' => 'Simpanan Pokok',
                'code' => 'simpanan-pokok',
                'description' => 'Simpanan yang wajib dibayar sekali saat mendaftar menjadi anggota',
                'minimum_amount' => 20000,
                'is_mandatory' => true,
                'is_withdrawable' => false,
                'is_auto_generate_monthly' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'cooperative_id' => $cooperative->id,
                'name' => 'Simpanan Wajib',
                'code' => 'simpanan-wajib',
                'description' => 'Simpanan yang wajib dibayar setiap bulan',
                'minimum_amount' => 20000,
                'is_mandatory' => true,
                'is_withdrawable' => true,
                'is_auto_generate_monthly' => true,
                'monthly_due_date' => 25,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'cooperative_id' => $cooperative->id,
                'name' => 'Simpanan Sukarela',
                'code' => 'simpanan-sukarela',
                'description' => 'Simpanan yang tidak wajib, bisa ditarik kapan saja',
                'minimum_amount' => 10000,
                'is_mandatory' => false,
                'is_withdrawable' => true,
                'is_auto_generate_monthly' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($savingTypes as $savingType) {
            SavingType::updateOrCreate(
                [
                    'cooperative_id' => $savingType['cooperative_id'],
                    'name' => $savingType['name'],
                ],
                $savingType
            );
        }

        $this->command->info('SavingTypeSeeder berhasil dijalankan!');
        $this->command->info('Jenis simpanan yang dibuat:');
        foreach ($savingTypes as $type) {
            $this->command->info("- {$type['name']} ({$type['code']}): Rp " . number_format($type['minimum_amount'], 0, ',', '.'));
        }
    }
}
