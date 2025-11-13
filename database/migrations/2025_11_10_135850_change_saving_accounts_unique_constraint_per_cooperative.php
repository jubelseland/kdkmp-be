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
        Schema::table('saving_accounts', function (Blueprint $table) {
            // Drop the old global unique constraint on account_number
            $table->dropUnique(['account_number']);
        });

        // Add composite unique constraint: cooperative_id + account_number
        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'account_number'], 'uniq_saving_account_per_coop');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_accounts', function (Blueprint $table) {
            // Drop composite unique constraint
            $table->dropUnique('uniq_saving_account_per_coop');
        });

        // Restore the old global unique constraint
        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->unique('account_number');
        });
    }
};
