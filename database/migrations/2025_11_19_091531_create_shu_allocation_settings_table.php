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
        Schema::create('shu_allocation_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true)->comment('Hanya satu yang aktif per koperasi');
            $table->text('description')->nullable()->comment('Keterangan pengaturan');
            $table->timestamps();
            $table->softDeletes();

            // Index untuk memastikan hanya satu yang aktif per koperasi
            $table->index(['cooperative_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_allocation_settings');
    }
};
