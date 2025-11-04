<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    // SQLite tidak support MODIFY, skip untuk testing environment
    if (DB::getDriverName() === 'sqlite') {
      return;
    }

    // Use raw SQL to avoid requiring doctrine/dbal for column modifications
    DB::statement("ALTER TABLE `members` MODIFY `nik` VARCHAR(255) NULL");
    DB::statement("ALTER TABLE `members` MODIFY `phone` VARCHAR(255) NULL");
    DB::statement("ALTER TABLE `members` MODIFY `address` TEXT NULL");
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    // SQLite tidak support MODIFY, skip untuk testing environment
    if (DB::getDriverName() === 'sqlite') {
      return;
    }

    DB::statement("ALTER TABLE `members` MODIFY `nik` VARCHAR(255) NOT NULL");
    DB::statement("ALTER TABLE `members` MODIFY `phone` VARCHAR(255) NOT NULL");
    DB::statement("ALTER TABLE `members` MODIFY `address` TEXT NOT NULL");
  }
};
