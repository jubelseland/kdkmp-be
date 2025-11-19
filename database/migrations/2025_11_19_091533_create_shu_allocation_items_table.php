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
        Schema::create('shu_allocation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shu_allocation_setting_id')->constrained('shu_allocation_settings')->cascadeOnDelete();
            $table->string('name')->comment('Nama alokasi (contoh: Jasa Modal, Jasa Usaha, Cadangan)');
            $table->string('code')->nullable()->comment('Kode identifikasi programmatic (contoh: jasa_modal, jasa_usaha)');
            $table->decimal('percentage', 5, 2)->comment('Persentase alokasi (0.00 - 100.00)');
            $table->integer('order')->default(0)->comment('Urutan tampil');
            $table->text('description')->nullable()->comment('Keterangan tambahan');
            $table->timestamps();

            // Index untuk performa
            $table->index('shu_allocation_setting_id');
            $table->index('order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_allocation_items');
    }
};
