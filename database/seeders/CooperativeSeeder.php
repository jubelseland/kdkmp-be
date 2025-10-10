<?php

namespace Database\Seeders;

use App\Models\Cooperative;
use App\Models\Village;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CooperativeSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    // Ambil Desa Kosambi
    $kosambi = Village::where('code', '3603102004')->first();

    if (!$kosambi) {
      $this->command->error('Village Kosambi not found. Please run VillageSeeder first.');
      return;
    }

    $cooperatives = [
      [
        'village_id' => $kosambi->id,
        'legal_number' => 'AHU-0033698.AH.01.29.TAHUN 2025',
        'name' => 'KDMP KOSAMBI SUKADIRI',
        'slug' => 'kdmp-kosambi-sukadiri',
        'address' => 'Jalan Raya Mauk Km. 14, Kampung Beji, Kosambi, Sukadiri, Kab. Tangerang, Banten, 15530',
        'phone' => '081234567890',
        'email' => 'info@kdmpkosambi.co.id',
        'established_date' => '2025-10-10',
        'logo' => null,
        'status' => 'active',
      ],
      [
        'village_id' => $kosambi->id,
        'legal_number' => 'AHU-0030970.AH.01.29.TAHUN 2025',
        'name' => 'KDMP MEKAR KONDANG',
        'slug' => 'kdmp-mekar-kondang',
        'address' => 'Jalan Lingkar Sdn Tuis I, Mekar Kondang, Sukadiri, Kab. Tangerang, Banten, 15530',
        'phone' => '081234567890',
        'email' => 'info@kdmpmekarkondang.co.id',
        'established_date' => '2025-10-10',
        'logo' => null,
        'status' => 'active',
      ],
    ];

    foreach ($cooperatives as $cooperative) {
      Cooperative::create($cooperative);
    }
  }
}
