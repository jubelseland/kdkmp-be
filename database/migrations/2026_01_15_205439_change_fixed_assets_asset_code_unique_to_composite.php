<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Change asset_code unique constraint from global to composite (cooperative_id + asset_code)
     * This allows different cooperatives to have the same asset code (e.g., ASET-20260115-0001)
     */
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            // Drop the existing unique constraint on asset_code
            $table->dropUnique(['asset_code']);

            // Add composite unique constraint (cooperative_id + asset_code)
            $table->unique(['cooperative_id', 'asset_code'], 'fixed_assets_cooperative_asset_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            // Drop composite unique constraint
            $table->dropUnique('fixed_assets_cooperative_asset_code_unique');

            // Restore original unique constraint on asset_code only
            $table->unique('asset_code');
        });
    }
};
