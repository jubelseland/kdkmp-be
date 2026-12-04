<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('open');

            // Bernilai 1 selama shift terbuka dan null setelah ditutup. Unique di bawah menjamin satu kasir
            // hanya punya satu shift terbuka (MySQL mengizinkan banyak null pada unique index).
            $table->boolean('open_lock')->nullable()->default(true);

            $table->timestamp('opened_at');
            $table->decimal('opening_cash', 15, 2)->default(0);
            $table->text('opening_note')->nullable();

            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            // Uang tunai yang seharusnya ada di laci: modal awal + penjualan tunai selama shift.
            $table->decimal('expected_cash', 15, 2)->nullable();
            // Uang tunai yang dihitung kasir saat tutup; selisih = dihitung - seharusnya (minus berarti kurang).
            $table->decimal('counted_cash', 15, 2)->nullable();
            $table->decimal('cash_difference', 15, 2)->nullable();
            // Rekap saat tutup (per metode bayar, jumlah transaksi) agar tidak berubah oleh retur di kemudian hari.
            $table->json('closing_summary')->nullable();
            $table->text('closing_note')->nullable();

            $table->timestamps();

            $table->unique(['cooperative_id', 'cashier_id', 'open_lock'], 'pos_shifts_one_open_per_cashier_unique');
            $table->index(['cooperative_id', 'opened_at']);
        });

        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->foreignId('pos_shift_id')->nullable()->after('cashier_id')->constrained('pos_shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_shift_id');
        });

        Schema::dropIfExists('pos_shifts');
    }
};
