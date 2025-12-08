<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProgramTypeSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    $programTypes = [
      [
        'code' => 'tabungan-haji',
        'name' => 'Tabungan Haji',
        'description' => 'Program tabungan khusus untuk persiapan ibadah haji.',
        'icon' => 'icons/haji.svg',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ],
      [
        'code' => 'tabungan-umrah',
        'name' => 'Tabungan Umrah',
        'description' => 'Program tabungan khusus untuk persiapan ibadah umrah.',
        'icon' => 'icons/umrah.svg',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ],
      [
        'code' => 'tabungan-kurban',
        'name' => 'Tabungan Kurban',
        'description' => 'Program tabungan khusus untuk pembelian hewan kurban.',
        'icon' => 'icons/kurban.svg',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ],
    ];

    DB::table('program_types')->insert($programTypes);
  }
}
