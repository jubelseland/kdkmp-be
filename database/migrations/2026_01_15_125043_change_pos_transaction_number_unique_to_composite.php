<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Change transaction_number unique constraint from global to composite (cooperative_id + transaction_number)
     * This allows different cooperatives to have the same transaction number (e.g., TRX202601150001)
     */
    public function up(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            // Drop the existing unique constraint on transaction_number
            $table->dropUnique(['transaction_number']);

            // Add composite unique constraint (cooperative_id + transaction_number)
            $table->unique(['cooperative_id', 'transaction_number'], 'pos_transactions_cooperative_transaction_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            // Drop composite unique constraint
            $table->dropUnique('pos_transactions_cooperative_transaction_unique');

            // Restore original unique constraint on transaction_number only
            $table->unique('transaction_number');
        });
    }
};
