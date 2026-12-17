<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->timestamp('refunded_at')->nullable()->after('status');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')->constrained('users')->nullOnDelete();
            // Shift yang lacinya mengeluarkan uang retur; null bila uang tidak diambil dari laci shift lain.
            $table->foreignId('refund_shift_id')->nullable()->after('refunded_by')->constrained('pos_shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_shift_id');
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn('refunded_at');
        });
    }
};
