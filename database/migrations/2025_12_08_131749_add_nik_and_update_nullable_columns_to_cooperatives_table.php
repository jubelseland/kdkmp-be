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
            // Add nik column as unique and nullable
            $table->string('nik')->nullable()->unique()->after('village_id');

            // Make existing columns nullable
            $table->string('legal_number')->nullable()->change();
            $table->text('address')->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->date('established_date')->nullable()->change();

            // Add indexes for frequently queried columns
            $table->index('phone');
            $table->index('email');
            $table->index('established_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            // Drop indexes
            $table->dropIndex(['phone']);
            $table->dropIndex(['email']);
            $table->dropIndex(['established_date']);

            // Remove nik column
            $table->dropUnique(['nik']);
            $table->dropColumn('nik');

            // Revert columns back to NOT NULL
            $table->string('legal_number')->nullable(false)->change();
            $table->text('address')->nullable(false)->change();
            $table->string('phone')->nullable(false)->change();
            $table->string('email')->nullable(false)->change();
            $table->date('established_date')->nullable(false)->change();
        });
    }
};
