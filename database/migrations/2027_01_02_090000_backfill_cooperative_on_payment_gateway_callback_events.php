<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Mengisi koperasi pada pembayaran VA yang tercatat tanpa koperasi, supaya yang perlu ditinjau
     * muncul di panel koperasinya.
     */
    public function up(): void
    {
        DB::table('payment_gateway_callback_events')
            ->whereNull('cooperative_id')
            ->whereNotNull('payment_gateway_session_id')
            ->update([
                'cooperative_id' => DB::raw('(select payment_gateway_sessions.cooperative_id from payment_gateway_sessions where payment_gateway_sessions.id = payment_gateway_callback_events.payment_gateway_session_id)'),
            ]);
    }

    public function down(): void {}
};
