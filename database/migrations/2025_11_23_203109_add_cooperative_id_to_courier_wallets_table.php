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

        // Update existing wallets dengan cooperative_id dari courier
        DB::statement('
            UPDATE courier_wallets 
            INNER JOIN couriers ON courier_wallets.courier_id = couriers.id 
            SET courier_wallets.cooperative_id = couriers.cooperative_id
        ');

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
