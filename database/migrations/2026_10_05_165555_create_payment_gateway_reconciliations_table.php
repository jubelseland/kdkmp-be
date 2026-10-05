<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil rekonsiliasi harian pembayaran VA dengan laporan bank (BTN /transfer-va/report).
     */
    public function up(): void
    {
        Schema::create('payment_gateway_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->date('reconciliation_date');
            $table->string('status', 20)->index();
            $table->unsignedInteger('bank_count')->default(0);
            $table->unsignedInteger('local_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('discrepancy_count')->default(0);
            $table->json('discrepancies')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'reconciliation_date'], 'pg_reconciliations_provider_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_reconciliations');
    }
};
