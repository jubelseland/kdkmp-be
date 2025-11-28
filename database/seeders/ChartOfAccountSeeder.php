<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChartOfAccountSeeder extends Seeder
{
  /**
   * Run the database seeds.
   * 
   * COA bersifat global (shared) untuk semua cooperative.
   * Data diambil dari file Excel: 1.3 DAFTAR COA APLIKASI.xlsx
   * 
   * Usage:
   * - php artisan db:seed --class=ChartOfAccountSeeder
   */
  public function run(): void
  {
    $this->command->info("Import COA Global (untuk semua cooperative)");

    // Array data COA dari Excel (111 akun)
    // Data di-hardcode dari file: 1.3 DAFTAR COA APLIKASI.xlsx
    $accounts = require __DIR__ . '/chart_of_accounts_data.php';

    $this->command->info("Total akun yang akan diimport: " . count($accounts));

    // Import/Update dalam transaction
    DB::beginTransaction();

    try {
      $created = 0;
      $updated = 0;
      $skipped = 0;

      foreach ($accounts as $accountData) {
        $code = $accountData['code'];

        // Cek apakah akun sudah ada dengan kode yang sama
        $existing = ChartOfAccount::where('code', $code)
          ->first();

        // Cek juga apakah ada akun dengan nama yang sama (untuk mapping kode lama)
        $existingByName = ChartOfAccount::where('name', $accountData['name'])
          ->where('code', '!=', $code)
          ->first();

        if ($existing) {
          // Update jika ada perubahan
          $hasChanges = false;
          $updateData = [];

          foreach (['name', 'account_type', 'category', 'normal_balance', 'cash_flow_category', 'order'] as $field) {
            if ($existing->$field != $accountData[$field]) {
              $updateData[$field] = $accountData[$field];
              $hasChanges = true;
            }
          }

          if ($hasChanges) {
            // Jangan update jika sudah locked dan ada transaksi
            if ($existing->is_locked) {
              $this->command->warn("Skipped (locked): $code - {$accountData['name']}");
              $skipped++;
              continue;
            }

            $existing->update($updateData);
            $this->command->line("Updated: $code - {$accountData['name']}");
            $updated++;
          }
        } elseif ($existingByName) {
          // Ada akun dengan nama sama tapi kode berbeda (mungkin kode lama)
          // Cek apakah akun lama sudah digunakan di transaksi
          $hasTransactions = DB::table('journal_entry_details')
            ->where('chart_of_account_id', $existingByName->id)
            ->exists();

          if ($hasTransactions) {
            // Jika sudah ada transaksi, nonaktifkan akun lama dan buat akun baru
            $this->command->warn("Akun dengan nama '{$accountData['name']}' sudah ada dengan kode '{$existingByName->code}' dan memiliki transaksi.");
            $this->command->line("  Akan membuat akun baru dengan kode '$code' dan menonaktifkan akun lama.");

            // Nonaktifkan akun lama
            $existingByName->update(['is_active' => false]);

            // Buat akun baru
            ChartOfAccount::create($accountData);
            $this->command->line("Created (new code): $code - {$accountData['name']} (old code: {$existingByName->code} deactivated)");
            $created++;
          } else {
            // Tidak ada transaksi, bisa update kode
            $existingByName->update([
              'code' => $code,
              'account_type' => $accountData['account_type'],
              'category' => $accountData['category'],
              'normal_balance' => $accountData['normal_balance'],
              'cash_flow_category' => $accountData['cash_flow_category'],
              'order' => $accountData['order'],
            ]);
            $this->command->line("Updated code: {$existingByName->code} -> $code - {$accountData['name']}");
            $updated++;
          }
        } else {
          // Create new
          ChartOfAccount::create($accountData);
          $this->command->line("Created: $code - {$accountData['name']}");
          $created++;
        }
      }

      DB::commit();

      $this->command->info("\n" . str_repeat("=", 80));
      $this->command->info("Import selesai!");
      $this->command->info("  - Created: $created");
      $this->command->info("  - Updated: $updated");
      $this->command->info("  - Skipped (locked): $skipped");
      $this->command->info("  - Total: " . ($created + $updated + $skipped));
    } catch (\Exception $e) {
      DB::rollBack();
      $this->command->error("Error: " . $e->getMessage());
      $this->command->error($e->getTraceAsString());
    }
  }
}
