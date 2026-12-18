<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar jurnal otomatis yang gagal dibuat. Sebelumnya kegagalan hanya masuk log, sehingga penjualan
 * terlihat normal tetapi tidak masuk laporan. Tiap baris dicoba ulang otomatis sampai berhasil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->string('source_label', 120)->nullable();
            $table->text('reason');
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 255)->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'kind'], 'journal_failures_source_unique');
            $table->index(['cooperative_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_failures');
    }
};
