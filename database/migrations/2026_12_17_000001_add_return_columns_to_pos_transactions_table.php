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
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->timestamp('refunded_at')->nullable()->after('status');
            $table->foreignId('refund_shift_id')
                ->nullable()
                ->after('refunded_at')
                ->constrained('pos_shifts')
                ->nullOnDelete();
            $table->timestamp('stock_restored_at')->nullable()->after('refund_shift_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->dropForeign(['refund_shift_id']);
            $table->dropColumn(['refunded_at', 'refund_shift_id', 'stock_restored_at']);
        });
    }
};
