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
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('code', 50); // Kode akun (contoh: 1.1.1.1 atau 1000, 1100, 1110)
            $table->string('name'); // Nama akun
            $table->enum('account_type', [
                'asset',           // Aset
                'liability',       // Liabilitas
                'equity',          // Ekuitas
                'revenue',         // Pendapatan
                'expense'          // Beban
            ]);
            $table->enum('normal_balance', ['debit', 'credit']); // Saldo normal
            $table->foreignId('parent_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete(); // Parent untuk hierarki
            $table->integer('level')->default(1); // Level hierarki (1 = utama, 2 = sub, dst)
            $table->integer('order')->default(0); // Urutan tampil
            $table->boolean('is_active')->default(true); // Status aktif
            $table->boolean('is_locked')->default(false); // Lock jika sudah ada transaksi
            $table->text('description')->nullable(); // Keterangan
            $table->timestamps();
            $table->softDeletes();

            // Index untuk performa
            $table->index(['cooperative_id', 'code']);
            $table->index(['cooperative_id', 'account_type']);
            $table->index('parent_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chart_of_accounts');
    }
};
