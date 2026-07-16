<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_callback_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->string('payment_request_id');
            $table->string('external_trx_id')->nullable();
            $table->unsignedBigInteger('payment_gateway_session_id')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'payment_request_id'], 'pg_callback_provider_preq_unique');
            $table->foreign('payment_gateway_session_id', 'pg_callback_session_fk')
                ->references('id')
                ->on('payment_gateway_sessions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_callback_events');
    }
};
