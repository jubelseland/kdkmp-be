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
        Schema::table('courier_wallets', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable()->after('courier_id')->constrained()->cascadeOnDelete();
            $table->index('cooperative_id');
        });

        // Update existing wallets dengan cooperative_id dari courier (SQLite-safe)
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('
                UPDATE courier_wallets
                INNER JOIN couriers ON courier_wallets.courier_id = couriers.id
                SET courier_wallets.cooperative_id = couriers.cooperative_id
            ');
        } else {
            DB::statement('
                UPDATE courier_wallets
                SET cooperative_id = (SELECT cooperative_id FROM couriers WHERE couriers.id = courier_wallets.courier_id)
                WHERE courier_id IS NOT NULL
            ');
        }

        // Set cooperative_id menjadi NOT NULL setelah data di-update
        Schema::table('courier_wallets', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courier_wallets', function (Blueprint $table) {
            $table->dropForeign(['cooperative_id']);
            $table->dropIndex(['cooperative_id']);
            $table->dropColumn('cooperative_id');
        });
    }
};
