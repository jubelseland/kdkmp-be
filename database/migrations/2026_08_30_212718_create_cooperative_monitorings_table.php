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
        Schema::create('cooperative_monitorings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporting_period_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('belum')->comment('belum|sudah');
            $table->date('visit_date')->nullable();
            $table->string('officer_name')->nullable()->comment('Nama petugas/tim monev, bebas teks');
            $table->text('notes')->nullable();
            $table->string('attachment_path')->nullable()->comment('Scan LHP/Berita Acara');
            $table->decimal('business_volume_override', 18, 2)->nullable()->comment('Omset manual kalau sistem belum dipakai');
            $table->decimal('assets_override', 18, 2)->nullable()->comment('Aset manual kalau sistem belum dipakai');
            $table->decimal('capital_override', 18, 2)->nullable()->comment('Modal manual kalau sistem belum dipakai');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cooperative_id', 'reporting_period_id'], 'cooperative_monitorings_coop_period_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cooperative_monitorings');
    }
};
