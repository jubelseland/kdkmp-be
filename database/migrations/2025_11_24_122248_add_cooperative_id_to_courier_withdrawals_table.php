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
        // Add cooperative_id column before courier_id using raw SQL
        // MySQL-specific syntax to add column at specific position
        DB::statement("
            ALTER TABLE courier_withdrawals 
            ADD COLUMN cooperative_id BIGINT UNSIGNED NULL AFTER id,
            ADD CONSTRAINT fk_courier_withdrawals_cooperative_id 
                FOREIGN KEY (cooperative_id) REFERENCES cooperatives(id) 
                ON DELETE CASCADE
        ");

        // Backfill cooperative_id from courier for existing records
        DB::statement("
            UPDATE courier_withdrawals cw
            INNER JOIN couriers c ON cw.courier_id = c.id
            SET cw.cooperative_id = c.cooperative_id
            WHERE cw.cooperative_id IS NULL
        ");

        // Make cooperative_id NOT NULL after backfilling
        DB::statement("
            ALTER TABLE courier_withdrawals 
            MODIFY COLUMN cooperative_id BIGINT UNSIGNED NOT NULL
        ");

        // Add index for multi-tenancy filtering
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->index('cooperative_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->dropForeign(['cooperative_id']);
            $table->dropIndex(['cooperative_id']);
            $table->dropColumn('cooperative_id');
        });
    }
};
