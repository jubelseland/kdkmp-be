<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PIN pembayaran anggota untuk membayar dengan saldo simpanan. Disimpan sebagai hash; percobaan salah
 * dihitung dan dikunci sementara.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('payment_pin')->nullable()->after('credit_limit_updated_at')->comment('Hash PIN pembayaran');
            $table->timestamp('payment_pin_set_at')->nullable()->after('payment_pin');
            $table->unsignedSmallInteger('payment_pin_failed_attempts')->default(0)->after('payment_pin_set_at');
            $table->timestamp('payment_pin_locked_until')->nullable()->after('payment_pin_failed_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['payment_pin', 'payment_pin_set_at', 'payment_pin_failed_attempts', 'payment_pin_locked_until']);
        });
    }
};
