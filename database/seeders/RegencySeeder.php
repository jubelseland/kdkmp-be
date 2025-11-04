<?php

namespace Database\Seeders;

use App\Models\Province;
use App\Models\Regency;
use Illuminate\Database\Seeder;

class RegencySeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    // Ambil Banten (code: 36)
    $banten = Province::where('code', '36')->first();

    if (!$banten) {
      $this->command->error('Province Banten not found. Please run ProvinceSeeder first.');
      return;
    }

    $regencies = [
      ['code' => '3601', 'name' => 'Kab. Pandeglang'],
      ['code' => '3602', 'name' => 'Kab. Lebak'],
      ['code' => '3603', 'name' => 'Kab. Tangerang'],
      ['code' => '3604', 'name' => 'Kab. Serang'],
      ['code' => '3671', 'name' => 'Kota Tangerang'],
      ['code' => '3672', 'name' => 'Kota Cilegon'],
      ['code' => '3673', 'name' => 'Kota Serang'],
      ['code' => '3674', 'name' => 'Kota Tangerang Selatan'],
    ];

    foreach ($regencies as $regency) {
      Regency::updateOrCreate(
        [
          'code' => $regency['code'],
          'province_id' => $banten->id,
        ],
        ['name' => $regency['name']]
      );
    }

    $this->command->info("✅ Regency seeder selesai! Total: " . count($regencies) . " kabupaten/kota.");
  }
}
