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

        // Use raw SQL to modify enum values
        DB::statement("ALTER TABLE `members` MODIFY `membership_status` ENUM('pending', 'active', 'inactive', 'suspended', 'resigned') DEFAULT 'pending'");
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

        // Revert back to original enum values
        DB::statement("ALTER TABLE `members` MODIFY `membership_status` ENUM('active', 'inactive', 'suspended', 'resigned') DEFAULT 'active'");
    }
};
