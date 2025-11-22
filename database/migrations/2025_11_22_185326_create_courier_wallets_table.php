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
        Schema::create('courier_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 15, 2)->default(0); // Saldo saat ini
            $table->decimal('total_earned', 15, 2)->default(0); // Total penghasilan
            $table->decimal('total_withdrawn', 15, 2)->default(0); // Total penarikan
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courier_wallets');
    }
};
