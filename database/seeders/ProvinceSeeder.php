<?php

namespace Database\Seeders;

use App\Models\Province;
use Illuminate\Database\Seeder;

class ProvinceSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    $provinces = [
      ['code' => '36', 'name' => 'Banten']
    ];

    foreach ($provinces as $province) {
      Province::updateOrCreate(
        ['code' => $province['code']],
        ['name' => $province['name']]
      );
    }

    $this->command->info("✅ Province seeder selesai! Total: " . count($provinces) . " provinsi.");
  }
}
