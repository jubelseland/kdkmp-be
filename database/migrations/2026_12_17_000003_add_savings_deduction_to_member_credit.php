<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Belanja kredit anggota (fase 2): pelunasan dengan potong simpanan sukarela.
 *
 * - Saldo minimal Simpanan Sukarela yang disisakan ditentukan pengurus per koperasi (keputusan A9).
 * - Potong simpanan hanya dengan persetujuan tertulis anggota (keputusan A8); persetujuan dicatat dan bisa dicabut.
 * - Pembayaran menyimpan transaksi simpanan yang dibuatnya, agar pembatalan dan retur bisa mengembalikan saldo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->decimal('member_credit_min_savings_balance', 15, 2)->default(0);
        });

        Schema::create('member_credit_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 150);
            $table->date('consent_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'revoked_at']);
        });

        Schema::table('member_receivable_payments', function (Blueprint $table) {
            $table->foreignId('saving_transaction_id')->nullable()->after('source_receivable_id')
                ->constrained('saving_transactions', indexName: 'mr_payment_saving_tx_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_receivable_payments', function (Blueprint $table) {
            $table->dropForeign('mr_payment_saving_tx_fk');
            $table->dropColumn('saving_transaction_id');
        });

        Schema::dropIfExists('member_credit_consents');

        Schema::table('cooperatives', function (Blueprint $table) {
            $table->dropColumn('member_credit_min_savings_balance');
        });
    }
};
