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
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('journal_number')->unique(); // Nomor jurnal (auto-generated)
            $table->date('journal_date'); // Tanggal jurnal
            $table->text('description'); // Keterangan jurnal
            $table->enum('journal_type', ['general', 'auto', 'adjusting', 'closing'])->default('general'); // Tipe jurnal
            $table->string('reference_type')->nullable(); // Tipe referensi (loan, saving_transaction, manual, dll)
            $table->unsignedBigInteger('reference_id')->nullable(); // ID referensi
            $table->enum('status', ['draft', 'posted', 'reversed'])->default('draft'); // Status jurnal
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete(); // User yang posting
            $table->timestamp('posted_at')->nullable(); // Waktu posting
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete(); // User yang reverse
            $table->timestamp('reversed_at')->nullable(); // Waktu reverse
            $table->text('notes')->nullable(); // Catatan tambahan
            $table->timestamps();
            $table->softDeletes();

            // Index untuk performa
            $table->index(['cooperative_id', 'journal_date']);
            $table->index(['cooperative_id', 'status']);
            $table->index(['cooperative_id', 'journal_type']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('journal_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
