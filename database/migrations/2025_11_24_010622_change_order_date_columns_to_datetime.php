<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Change column types to datetime
        // MySQL will automatically convert DATE to DATETIME by adding 00:00:00 as time
        Schema::table('orders', function (Blueprint $table) {
            // Change date columns to datetime
            $table->dateTime('order_date')->change();
            $table->dateTime('confirmation_date')->nullable()->change();
            $table->dateTime('delivery_date')->nullable()->change();
            $table->dateTime('completed_date')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Convert back to date (this will truncate time information)
            $table->date('order_date')->change();
            $table->date('confirmation_date')->nullable()->change();
            $table->date('delivery_date')->nullable()->change();
            $table->date('completed_date')->nullable()->change();
        });
    }
};
