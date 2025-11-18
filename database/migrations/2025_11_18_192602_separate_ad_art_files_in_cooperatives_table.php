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
        Schema::table('cooperatives', function (Blueprint $table) {
            // Rename ad_art_file to ad_file
            $table->renameColumn('ad_art_file', 'ad_file');
        });

        Schema::table('cooperatives', function (Blueprint $table) {
            // Add art_file column after ad_file
            $table->string('art_file')->nullable()->after('ad_file');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            // Drop art_file column
            $table->dropColumn('art_file');
        });

        Schema::table('cooperatives', function (Blueprint $table) {
            // Rename ad_file back to ad_art_file
            $table->renameColumn('ad_file', 'ad_art_file');
        });
    }
};
