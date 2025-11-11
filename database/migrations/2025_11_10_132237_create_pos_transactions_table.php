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
        Schema::create('pos_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 50)->unique();

            // Store & User
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cashier_id')->comment('User yang input')->constrained('users')->restrictOnDelete();

            // Customer
            $table->foreignId('member_id')->nullable()->comment('Null jika walk-in')->constrained()->nullOnDelete();
            $table->string('customer_name')->nullable()->comment('Nama walk-in customer');

            // Amounts
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_percentage', 5, 2)->nullable()->comment('Member discount %');
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);

            // Payment
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->decimal('cash_received', 15, 2)->default(0);
            $table->decimal('change_amount', 15, 2)->default(0);

            // Additional Info
            $table->text('notes')->nullable();
            $table->date('transaction_date');

            // Status
            $table->enum('status', ['completed', 'cancelled', 'refunded'])->default('completed');

            // Timestamps
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('transaction_number');
            $table->index(['store_id', 'transaction_date']);
            $table->index(['cooperative_id', 'transaction_date']);
            $table->index('member_id');
            $table->index('status');
            $table->index('cashier_id');
            $table->index('transaction_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_transactions');
    }
};
