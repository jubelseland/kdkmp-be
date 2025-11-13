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
        // Drop global unique constraint first
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['member_number']);
        });

        // Modify column to nullable
        Schema::table('members', function (Blueprint $table) {
            $table->string('member_number')->nullable()->change();
        });

        // Add composite unique constraint: cooperative_id + member_number
        // This allows same member_number in different cooperatives
        Schema::table('members', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'member_number'], 'uniq_member_number_per_coop');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop composite unique constraint
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique('uniq_member_number_per_coop');
        });

        // Modify column back to not nullable
        // Note: This will fail if there are NULL values in the column
        Schema::table('members', function (Blueprint $table) {
            $table->string('member_number')->nullable(false)->change();
        });

        // Add global unique constraint back
        Schema::table('members', function (Blueprint $table) {
            $table->unique('member_number');
        });
    }
};
