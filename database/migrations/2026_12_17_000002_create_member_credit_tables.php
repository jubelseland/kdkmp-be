<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Belanja kredit anggota (fase 1): limit per anggota, tagihan dari belanja kredit di kasir,
 * pelunasan dengan alokasi ke tagihan tertua, dan jejak perubahan limit.
 *
 * Tagihan dan pembayaran tidak punya soft delete: keduanya hanya bisa dibatalkan, bukan dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'virtual_account', 'member_credit', 'other') NOT NULL");

        Schema::table('members', function (Blueprint $table) {
            $table->decimal('credit_limit', 15, 2)->default(0)->after('membership_status');
            $table->foreignId('credit_limit_updated_by')->nullable()->after('credit_limit')->constrained('users')->nullOnDelete();
            $table->timestamp('credit_limit_updated_at')->nullable()->after('credit_limit_updated_by');
        });

        Schema::create('member_credit_limit_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_limit', 15, 2);
            $table->decimal('new_limit', 15, 2);
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'created_at']);
        });

        Schema::create('member_receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_transaction_id')->unique()->constrained('pos_transactions')->restrictOnDelete();
            $table->date('transaction_date');
            $table->date('due_date');
            $table->decimal('amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2);
            // open: belum lunas, paid: lunas, cancelled: dibatalkan karena retur, written_off: dihapus buku.
            $table->string('status', 20)->default('open');
            $table->foreignId('over_limit_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('over_limit_reason', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamp('written_off_at')->nullable();
            $table->foreignId('written_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('write_off_reason', 500)->nullable();
            $table->string('write_off_decision_ref', 100)->nullable();
            $table->foreignId('write_off_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->timestamps();

            $table->index(['cooperative_id', 'status', 'due_date']);
            $table->index(['member_id', 'status', 'transaction_date']);
        });

        Schema::create('member_receivable_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('payment_number', 40);
            // payment: pelunasan dari anggota, refund: kelebihan bayar dikembalikan ke anggota (uang keluar).
            $table->string('direction', 10)->default('payment');
            // cash: tunai (masuk laci shift bila ada), bank_transfer: masuk rekening koperasi.
            $table->string('method', 20);
            $table->decimal('amount', 15, 2);
            // pending: transfer menunggu konfirmasi, confirmed: sudah mengurangi tagihan, cancelled: dibatalkan.
            $table->string('status', 20);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('pos_shift_id')->nullable()->constrained('pos_shifts')->nullOnDelete();
            $table->foreignId('source_receivable_id')->nullable()->constrained('member_receivables')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('cancel_shift_id')->nullable()->constrained('pos_shifts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cooperative_id', 'payment_number']);
            $table->unique(['cooperative_id', 'idempotency_key']);
            $table->index(['member_id', 'status']);
            $table->index(['pos_shift_id', 'method', 'status']);
        });

        Schema::create('member_receivable_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_receivable_payment_id')->constrained(indexName: 'mr_alloc_payment_fk')->cascadeOnDelete();
            $table->foreignId('member_receivable_id')->constrained(indexName: 'mr_alloc_receivable_fk')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            // Alokasi yang dilepas (pembayaran dibatalkan atau tagihan diretur) tetap tersimpan sebagai jejak.
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['member_receivable_id', 'released_at'], 'mr_alloc_receivable_released_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_receivable_allocations');
        Schema::dropIfExists('member_receivable_payments');
        Schema::dropIfExists('member_receivables');
        Schema::dropIfExists('member_credit_limit_changes');

        Schema::table('members', function (Blueprint $table) {
            $table->dropForeign(['credit_limit_updated_by']);
            $table->dropColumn(['credit_limit', 'credit_limit_updated_by', 'credit_limit_updated_at']);
        });

        DB::table('payment_methods')->where('type', 'member_credit')->update(['type' => 'other', 'is_active' => false]);
        DB::statement("ALTER TABLE payment_methods MODIFY COLUMN type ENUM('cash', 'bank_transfer', 'qris', 'ewallet', 'virtual_account', 'other') NOT NULL");
    }
};
