<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            // Tambah kolom is_official setelah is_active
            $table->boolean('is_official')->default(false)->after('is_active');

            // Index untuk query cepat
            $table->index(['cooperative_id', 'is_official']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            // Drop index dulu sebelum drop column
            $table->dropIndex(['cooperative_id', 'is_official']);
            $table->dropColumn('is_official');
        });
    }
};
