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
        Schema::create('simkopdes_outboxes', function (Blueprint $table) {
            $table->id();
            $table->uuid('correlation_id')->unique();

            $table->string('endpoint');
            $table->string('http_method')->default('POST');

            $table->nullableMorphs('related');

            $table->json('payload_json')->nullable();
            $table->text('payload_encrypted')->nullable();

            $table->string('status')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();

            $table->text('last_error')->nullable();
            $table->json('last_response_json')->nullable();
            $table->unsignedSmallInteger('last_response_status')->nullable();

            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('simkopdes_outboxes');
    }
};
