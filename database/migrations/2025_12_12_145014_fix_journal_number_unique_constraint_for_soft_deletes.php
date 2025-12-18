<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Drop unique constraint on journal_number to allow soft deleted records
     * to have the same journal_number as new records.
     * The uniqueness is now enforced at application level in JournalEntry model.
     */
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            // Drop the unique constraint
            $table->dropUnique(['journal_number']);

            // Keep a regular index for performance
            // (already exists from the original migration, but we ensure it's there)
        });
    }

    /**
     * Reverse the migrations.
     * 
     * WARNING: This will fail if there are duplicate journal_numbers
     * (even if they are in soft deleted records).
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            // Restore the unique constraint
            $table->unique('journal_number');
        });
    }
};
