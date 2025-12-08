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
        Schema::create('member_resignations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('resignation_number')->unique()->comment('Nomor pengajuan pengunduran diri');
            $table->text('reason')->comment('Alasan pengunduran diri');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->comment('Status pengajuan');
            $table->date('request_date')->comment('Tanggal pengajuan');
            $table->date('approval_date')->nullable()->comment('Tanggal persetujuan');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete()->comment('Admin yang menyetujui');
            $table->text('approval_notes')->nullable()->comment('Catatan persetujuan/penolakan');
            $table->date('resign_date')->nullable()->comment('Tanggal efektif pengunduran diri');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_resignations');
    }
};
