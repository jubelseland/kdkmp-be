<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Antrean tinjau untuk pembayaran yang diterima BTN tetapi tidak bisa di-settle otomatis
     * (mis. callback datang setelah VA kedaluwarsa dan transaksinya sudah dibatalkan).
     */
    public function up(): void
    {
        Schema::table('payment_gateway_callback_events', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('review_status', 20)->nullable()->after('payload')->index();
            $table->text('review_reason')->nullable()->after('review_status');
            $table->text('review_notes')->nullable()->after('review_reason');
            $table->foreignId('reviewed_by')->nullable()->after('review_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('payment_gateway_callback_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('cooperative_id');
            $table->dropColumn(['review_status', 'review_reason', 'review_notes', 'reviewed_at']);
        });
    }
};
