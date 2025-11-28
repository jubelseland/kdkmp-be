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
        Schema::create('shu_allocation_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->comment('Nama alokasi (contoh: Anggota Berjasa, Anggota Penyimpan) - bisa diubah super admin');
            $table->string('code')->unique()->comment('Kode identifikasi programmatic (contoh: jasa_usaha, jasa_modal)');
            $table->enum('allocation_type', ['wajib', 'opsional'])->default('wajib')->comment('Tipe alokasi: wajib atau opsional');
            $table->foreignId('chart_of_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete()->comment('Mapping ke akun COA');
            $table->integer('order')->default(0)->comment('Urutan tampil (order 1-9 untuk 9 kategori default)');
            $table->timestamps();
            $table->softDeletes();

            $table->index('code');
            $table->index('allocation_type');
            $table->index('order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_allocation_types');
    }
};
