<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // MySQL requires raw SQL to modify enum values
        // Add 'on_hold' to the existing enum
        DB::statement("ALTER TABLE delivery_trackings MODIFY COLUMN status ENUM('assigned', 'picked_up', 'on_the_way', 'arrived', 'delivered', 'on_hold') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove 'on_hold' from enum (revert to original)
        // Note: This will fail if there are existing records with 'on_hold' status
        DB::statement("ALTER TABLE delivery_trackings MODIFY COLUMN status ENUM('assigned', 'picked_up', 'on_the_way', 'arrived', 'delivered') NOT NULL");
    }
};
