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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('order_number', 50)->unique();
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('delivery_fee', 15, 2)->default(0);
            $table->decimal('admin_fee', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->enum('delivery_type', ['pickup', 'delivery'])->default('delivery');
            $table->foreignId('delivery_address_id')->nullable()->constrained('member_addresses')->cascadeOnDelete();
            $table->string('prescription_file', 255)->nullable();
            $table->enum('status', ['pending', 'confirmed', 'processed', 'on_delivery', 'delivered', 'completed', 'cancelled'])->default('pending');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->cascadeOnDelete();
            $table->string('transfer_proof', 255)->nullable();
            $table->text('order_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->date('order_date');
            $table->date('confirmation_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->date('completed_date')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['cooperative_id', 'member_id', 'status']);
            $table->index(['status', 'order_date']);
            $table->index(['delivery_address_id']);
            $table->index(['processed_by', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
