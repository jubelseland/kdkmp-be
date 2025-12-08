<?php

namespace Database\Seeders;

use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    // Ambil koperasi pertama
    $cooperative = Cooperative::first();

    if (!$cooperative) {
      $this->command->error('Cooperative not found. Please run CooperativeSeeder first.');
      return;
    }

    // 1. Super Admin (cooperative_id = null, bisa akses semua)
    $superAdmin = User::create([
      'cooperative_id' => null, // Super admin tidak terikat koperasi
      'name' => 'Super Admin',
      'email' => 'superadmin@kdkmp.co.id',
      'password' => Hash::make('gUPXwnPbi4dsbX2'),
      'email_verified_at' => now(),
      'status' => 'approved',
    ]);

    // 2. Admin Koperasi
    $cooperativeAdmin = User::create([
      'cooperative_id' => $cooperative->id,
      'name' => 'Ketua Koperasi',
      'email' => 'ketuakoperasi@kdkmp.co.id',
      'password' => Hash::make('gUPXwnPbi4dsbX2'),
      'email_verified_at' => now(),
      'status' => 'approved',
    ]);

    $this->command->info('Users created successfully:');
    $this->command->info('- Super Admin: superadmin@kdkmp.co.id');
    $this->command->info('- Ketua Koperasi: ketuakoperasi@kdkmp.co.id');
    $this->command->info('Password for all users: gUPXwnPbi4dsbX2');
  }
}
