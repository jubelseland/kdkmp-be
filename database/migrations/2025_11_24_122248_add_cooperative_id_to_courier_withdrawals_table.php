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
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        // Backfill cooperative_id from courier for existing records (SQLite-safe)
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('
                UPDATE courier_withdrawals cw
                INNER JOIN couriers c ON cw.courier_id = c.id
                SET cw.cooperative_id = c.cooperative_id
                WHERE cw.cooperative_id IS NULL
            ');
        } else {
            DB::statement('
                UPDATE courier_withdrawals
                SET cooperative_id = (SELECT cooperative_id FROM couriers WHERE couriers.id = courier_withdrawals.courier_id)
                WHERE courier_id IS NOT NULL AND cooperative_id IS NULL
            ');
        }

        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable(false)->change();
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
