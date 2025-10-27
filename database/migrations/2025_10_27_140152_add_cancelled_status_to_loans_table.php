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
        Schema::table('loans', function (Blueprint $table) {
            // Modify the status enum to include 'cancelled'
            $table->enum('status', ['pending', 'approved', 'rejected', 'active', 'completed', 'defaulted', 'cancelled'])
                ->default('pending')
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            // Revert the status enum to original values
            $table->enum('status', ['pending', 'approved', 'rejected', 'active', 'completed', 'defaulted'])
                ->default('pending')
                ->change();
        });
    }
};
