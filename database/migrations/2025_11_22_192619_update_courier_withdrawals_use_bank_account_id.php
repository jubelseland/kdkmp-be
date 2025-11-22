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
            // Drop old bank columns
            $table->dropColumn(['bank_name', 'account_number', 'account_holder_name']);

            // Add courier_bank_id
            $table->foreignId('courier_bank_id')->after('courier_id')->nullable()->constrained('courier_bank_accounts')->nullOnDelete();

            // Add index
            $table->index('courier_bank_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            // Drop courier_bank_id
            $table->dropForeign(['courier_bank_id']);
            $table->dropColumn('courier_bank_id');

            // Restore old bank columns
            $table->string('bank_name', 100)->after('notes');
            $table->string('account_number', 50)->after('bank_name');
            $table->string('account_holder_name', 255)->after('account_number');
        });
    }
};
