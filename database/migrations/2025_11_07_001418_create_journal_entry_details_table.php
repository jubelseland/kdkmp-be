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
        Schema::create('journal_entry_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete(); // Foreign key ke journal_entries
            $table->foreignId('chart_of_account_id')->constrained()->restrictOnDelete(); // Foreign key ke chart_of_accounts
            $table->decimal('debit_amount', 15, 2)->default(0); // Jumlah debit
            $table->decimal('credit_amount', 15, 2)->default(0); // Jumlah kredit
            $table->text('description')->nullable(); // Keterangan detail
            $table->string('reference')->nullable(); // Referensi tambahan (opsional)
            $table->integer('order')->default(0); // Urutan tampil
            $table->timestamps();

            // Index untuk performa
            $table->index('journal_entry_id');
            $table->index('chart_of_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_entry_details');
    }
};
