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
    Schema::create('cash_ledger', function (Blueprint $table) {
      $table->id();

      // Tenant context
      $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();

      // Reference to the source transaction
      $table->string('reference_type', 50); // e.g. order, loan, loan_payment, saving_transaction, saving_withdrawal
      $table->unsignedBigInteger('reference_id');
      $table->string('reference_number', 100)->index();

      // Optional relations for filtering/reporting
      $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
      $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();

      // When the cash movement is considered final
      $table->dateTime('transaction_date')->index();

      // Cash movement amounts (mutually exclusive but not enforced at DB level)
      $table->decimal('inflow', 15, 2)->default(0);
      $table->decimal('outflow', 15, 2)->default(0);

      // Human readable context
      $table->text('description')->nullable();

      // Lifecycle & audit
      $table->string('status', 20)->default('posted'); // posted | reversed
      $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
      $table->dateTime('posted_at')->nullable();
      $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
      $table->dateTime('reversed_at')->nullable();

      $table->timestamps();

      // Guard idempotency: one source transaction -> one ledger row per cooperative
      $table->unique(['cooperative_id', 'reference_type', 'reference_id'], 'uniq_cash_ledger_source');

      // Helpful composite indexes for typical filters
      $table->index(['cooperative_id', 'transaction_date'], 'idx_cash_ledger_coop_date');
      $table->index(['cooperative_id', 'member_id'], 'idx_cash_ledger_member');
      $table->index(['cooperative_id', 'payment_method_id'], 'idx_cash_ledger_method');
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('cash_ledger');
  }
};
