<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_gateway_sessions', function (Blueprint $table) {
            $table->string('va_strategy', 20)->nullable()->after('channel');
            $table->string('customer_no', 12)->nullable()->after('va_strategy')->index();
            $table->string('partner_service_id', 8)->nullable()->after('customer_no');
            $table->string('payment_request_id')->nullable()->after('external_trx_id');
            $table->string('idempotency_key')->nullable()->after('payment_request_id');

            $table->unique(['provider', 'external_trx_id'], 'pg_sessions_provider_trx_unique');
            $table->unique(['provider', 'payment_request_id'], 'pg_sessions_provider_preq_unique');
            $table->unique(['idempotency_key'], 'pg_sessions_idempotency_unique');
            $table->index(['provider', 'channel', 'status', 'external_trx_id'], 'pg_sessions_callback_trx_idx');
            $table->index(['provider', 'channel', 'status', 'external_order_id'], 'pg_sessions_callback_va_idx');
            $table->index(['status', 'expired_at'], 'pg_sessions_status_expired_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payment_gateway_sessions', function (Blueprint $table) {
            $table->dropUnique('pg_sessions_provider_trx_unique');
            $table->dropUnique('pg_sessions_provider_preq_unique');
            $table->dropUnique('pg_sessions_idempotency_unique');
            $table->dropIndex('pg_sessions_callback_trx_idx');
            $table->dropIndex('pg_sessions_callback_va_idx');
            $table->dropIndex('pg_sessions_status_expired_idx');

            $table->dropColumn([
                'va_strategy',
                'customer_no',
                'partner_service_id',
                'payment_request_id',
                'idempotency_key',
            ]);
        });
    }
};
