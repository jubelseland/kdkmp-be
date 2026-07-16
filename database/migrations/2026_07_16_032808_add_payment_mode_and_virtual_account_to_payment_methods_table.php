<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('payment_mode', 20)->default('manual')->after('type');
        });

        // Expand MySQL enum to include virtual_account for automatic gateway payments.
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'virtual_account', 'other') NOT NULL");
    }

    public function down(): void
    {
        DB::table('payment_methods')
            ->where('type', 'virtual_account')
            ->update(['type' => 'other']);

        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'other') NOT NULL");

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropColumn('payment_mode');
        });
    }
};
