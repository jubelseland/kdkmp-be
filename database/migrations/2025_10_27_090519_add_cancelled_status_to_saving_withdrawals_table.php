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
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            // Modify the status enum to include 'cancelled'
            $table->enum('status', ['requested', 'approved', 'rejected', 'disbursed', 'cancelled'])->default('requested')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            // Revert back to original enum values
            $table->enum('status', ['requested', 'approved', 'rejected', 'disbursed'])->default('requested')->change();
        });
    }
};
