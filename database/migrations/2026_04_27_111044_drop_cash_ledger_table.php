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
        Schema::dropIfExists('cash_ledger');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('cash_ledger', function (Blueprint $table) {
            $table->id();

            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();

            $table->string('reference_type', 50);
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_number', 100)->index();

            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();

            $table->dateTime('transaction_date')->index();

            $table->decimal('inflow', 15, 2)->default(0);
            $table->decimal('outflow', 15, 2)->default(0);

            $table->text('description')->nullable();

            $table->string('status', 20)->default('posted');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reversed_at')->nullable();

            $table->timestamps();

            $table->unique(['cooperative_id', 'reference_type', 'reference_id'], 'uniq_cash_ledger_source');

            $table->index(['cooperative_id', 'transaction_date'], 'idx_cash_ledger_coop_date');
            $table->index(['cooperative_id', 'member_id'], 'idx_cash_ledger_member');
            $table->index(['cooperative_id', 'payment_method_id'], 'idx_cash_ledger_method');
        });
    }
};
