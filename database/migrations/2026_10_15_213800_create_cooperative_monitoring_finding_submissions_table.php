<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan bukti tindak lanjut dari koperasi per rekomendasi (monitoring dua arah).
 * Riwayat disimpan: setiap unggah ulang setelah ditolak = baris baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperative_monitoring_finding_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_monitoring_finding_id')
                ->constrained('cooperative_monitoring_findings', indexName: 'cmf_submissions_finding_fk')
                ->cascadeOnDelete();
            $table->json('file_paths')->comment('Bukti tindak lanjut (PDF/JPG/PNG)');
            $table->json('file_names')->nullable()->comment('Nama file asli, keyed by path');
            $table->text('notes')->comment('Keterangan tindak lanjut dari koperasi');
            $table->string('status', 20)->default('pending')->index()->comment('pending | accepted | rejected');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable()->comment('Catatan verifikasi dinas (wajib saat ditolak)');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_monitoring_finding_submissions');
    }
};
