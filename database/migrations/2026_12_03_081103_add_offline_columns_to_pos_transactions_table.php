<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            // Transaksi yang dibuat di kasir offline lalu dikirim saat koneksi kembali.
            $table->uuid('offline_uuid')->nullable()->after('transaction_number');
            $table->string('offline_number', 40)->nullable()->after('offline_uuid');
            $table->timestamp('offline_created_at')->nullable()->after('offline_number');
            // Catatan untuk pengelola, misalnya stok yang kurang atau harga yang berubah saat sinkron.
            $table->text('review_note')->nullable()->after('notes');

            // Kirim ulang yang sama tidak boleh membuat transaksi ganda.
            $table->unique(['cooperative_id', 'offline_uuid'], 'pos_transactions_cooperative_offline_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->dropUnique('pos_transactions_cooperative_offline_uuid_unique');
            $table->dropColumn(['offline_uuid', 'offline_number', 'offline_created_at', 'review_note']);
        });
    }
};
