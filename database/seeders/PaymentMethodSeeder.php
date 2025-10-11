<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PaymentMethod;
use App\Models\Cooperative;

class PaymentMethodSeeder extends Seeder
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

    $paymentMethods = [
      [
        'cooperative_id' => $cooperative->id,
        'name' => 'Cash',
        'type' => 'cash',
        'account_details' => null,
        'is_active' => true,
        'requires_proof' => false,
        'icon' => 'heroicon-o-banknotes',
        'created_at' => now(),
        'updated_at' => now(),
      ],
    ];

    foreach ($paymentMethods as $paymentMethod) {
      PaymentMethod::create($paymentMethod);
    }

    $this->command->info('PaymentMethodSeeder berhasil dijalankan!');
    $this->command->info('Dibuat ' . count($paymentMethods) . ' payment methods untuk cooperative: ' . $cooperative->name);
  }
}
