<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metode pembayaran "Saldo simpanan anggota": jenis baru plus cakupan simpanan yang boleh dipakai.
 * Pemakaian saldo di transaksi belum aktif; ini baru pengaturannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'virtual_account', 'member_credit', 'saving_balance', 'other') NOT NULL");

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('saving_balance_scope', 20)
                ->nullable()
                ->after('allowed_transaction_types')
                ->comment('Cakupan simpanan untuk metode saving_balance: voluntary | withdrawable');
        });
    }

    public function down(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropColumn('saving_balance_scope');
        });

        DB::table('payment_methods')->where('type', 'saving_balance')->update(['type' => 'other', 'is_active' => false]);
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'virtual_account', 'member_credit', 'other') NOT NULL");
    }
};
