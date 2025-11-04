<?php

namespace Database\Seeders;

use App\Models\Regency;
use App\Models\District;
use Illuminate\Database\Seeder;

class DistrictSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    // Ambil Kabupaten Tangerang (code: 3603)
    $tangerang = Regency::where('code', '3603')->first();

    if (!$tangerang) {
      $this->command->error('Regency Kabupaten Tangerang not found. Please run RegencySeeder first.');
      return;
    }

    // Data 29 kecamatan di Kabupaten Tangerang berdasarkan Kemendagri
    $districts = [
      ['code' => '360301', 'name' => 'Balaraja'],          // 36.03.01
      ['code' => '360302', 'name' => 'Jayanti'],           // 36.03.02
      ['code' => '360303', 'name' => 'Tigaraksa'],         // 36.03.03
      ['code' => '360304', 'name' => 'Jambe'],             // 36.03.04
      ['code' => '360305', 'name' => 'Cisoka'],            // 36.03.05
      ['code' => '360306', 'name' => 'Kresek'],            // 36.03.06
      ['code' => '360307', 'name' => 'Kronjo'],            // 36.03.07
      ['code' => '360308', 'name' => 'Mauk'],              // 36.03.08
      ['code' => '360309', 'name' => 'Kemiri'],            // 36.03.09
      ['code' => '360310', 'name' => 'Sukadiri'],          // 36.03.10
      ['code' => '360311', 'name' => 'Rajeg'],             // 36.03.11
      ['code' => '360312', 'name' => 'Pasar Kemis'],       // 36.03.12
      ['code' => '360313', 'name' => 'Teluknaga'],         // 36.03.13
      ['code' => '360314', 'name' => 'Kosambi'],           // 36.03.14
      ['code' => '360315', 'name' => 'Pakuhaji'],          // 36.03.15
      ['code' => '360316', 'name' => 'Sepatan'],           // 36.03.16
      ['code' => '360317', 'name' => 'Curug'],             // 36.03.17
      ['code' => '360318', 'name' => 'Cikupa'],            // 36.03.18
      ['code' => '360319', 'name' => 'Panongan'],          // 36.03.19
      ['code' => '360320', 'name' => 'Legok'],             // 36.03.20
      ['code' => '360321', 'name' => 'Pagedangan'],        // 36.03.22
      ['code' => '360322', 'name' => 'Cisauk'],            // 36.03.23
      ['code' => '360323', 'name' => 'Sukamulya'],        // 36.03.27
      ['code' => '360324', 'name' => 'Kelapa Dua'],       // 36.03.28
      ['code' => '360325', 'name' => 'Sindang Jaya'],     // 36.03.29
      ['code' => '360326', 'name' => 'Sepatan Timur'],    // 36.03.30
      ['code' => '360327', 'name' => 'Solear'],           // 36.03.31
      ['code' => '360328', 'name' => 'Gunung Kaler'],     // 36.03.32
      ['code' => '360329', 'name' => 'Mekarbaru'],        // 36.03.33
    ];

    foreach ($districts as $district) {
      try {
        // Cek termasuk soft deleted records
        $districtModel = District::withTrashed()
          ->where('code', $district['code'])
          ->first();

        if ($districtModel) {
          // Update jika sudah ada (restore jika soft deleted)
          if ($districtModel->trashed()) {
            $districtModel->restore();
          }
          $districtModel->update([
            'name' => $district['name'],
            'regency_id' => $tangerang->id,
          ]);
        } else {
          // Create jika belum ada
          District::create([
            'code' => $district['code'],
            'name' => $district['name'],
            'regency_id' => $tangerang->id,
          ]);
        }
      } catch (\Illuminate\Database\QueryException $e) {
        // Handle duplicate entry error (code 23000)
        if ($e->getCode() == 23000 && str_contains($e->getMessage(), 'Duplicate entry')) {
          // Record sudah ada, update saja
          $existing = District::withTrashed()
            ->where('code', $district['code'])
            ->first();

          if ($existing) {
            if ($existing->trashed()) {
              $existing->restore();
            }
            $existing->update([
              'name' => $district['name'],
              'regency_id' => $tangerang->id,
            ]);
            $this->command->info("Updated district: {$district['code']} - {$district['name']}");
          }
        } else {
          // Re-throw jika bukan duplicate error
          throw $e;
        }
      }
    }

    $this->command->info("✅ District seeder selesai! Total: " . count($districts) . " kecamatan.");
  }
}
