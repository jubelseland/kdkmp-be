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
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            // Add payment_method column if not exists
            if (!Schema::hasColumn('courier_withdrawals', 'payment_method')) {
                $table->enum('payment_method', ['cash', 'transfer'])->nullable()->after('disbursed_by');
            }
            // Drop bank_reference_number column - no longer needed
            if (Schema::hasColumn('courier_withdrawals', 'bank_reference_number')) {
                $table->dropColumn('bank_reference_number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            if (Schema::hasColumn('courier_withdrawals', 'payment_method')) {
                $table->dropColumn('payment_method');
            }
            // Restore bank_reference_number column if needed
            if (!Schema::hasColumn('courier_withdrawals', 'bank_reference_number')) {
                $table->string('bank_reference_number')->nullable()->after('disbursed_by');
            }
        });
    }
};
