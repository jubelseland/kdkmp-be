<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add 'opening_balance' to journal_type enum
        DB::statement("ALTER TABLE journal_entries MODIFY COLUMN journal_type ENUM('general', 'auto', 'adjusting', 'closing', 'opening_balance') DEFAULT 'general'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove 'opening_balance' from journal_type enum
        DB::statement("ALTER TABLE journal_entries MODIFY COLUMN journal_type ENUM('general', 'auto', 'adjusting', 'closing') DEFAULT 'general'");
    }
};
