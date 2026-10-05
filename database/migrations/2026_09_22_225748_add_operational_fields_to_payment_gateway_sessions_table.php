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
        Schema::table('payment_gateway_sessions', function (Blueprint $table) {
            $table->string('create_external_id')->nullable()->after('external_trx_id');
            $table->unsignedInteger('attempt_count')->default(0)->after('idempotency_key');
            $table->timestamp('last_attempted_at')->nullable()->after('attempt_count');
            $table->timestamp('last_inquired_at')->nullable()->after('last_attempted_at');
            $table->string('provider_status', 50)->nullable()->after('status');
            $table->string('failure_code', 100)->nullable()->after('provider_status');
            $table->text('failure_message')->nullable()->after('failure_code');

            $table->index(['status', 'last_attempted_at'], 'pg_sessions_status_attempt_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_gateway_sessions', function (Blueprint $table) {
            $table->dropIndex('pg_sessions_status_attempt_idx');
            $table->dropColumn([
                'create_external_id',
                'attempt_count',
                'last_attempted_at',
                'last_inquired_at',
                'provider_status',
                'failure_code',
                'failure_message',
            ]);
        });
    }
};
