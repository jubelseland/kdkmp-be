<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'carts', 'member_addresses', 'payment_gateway_sessions'] as $table) {
            DB::table($table)->whereNull('user_id')->whereNotNull('member_id')->update([
                'user_id' => DB::raw("(select members.user_id from members where members.id = {$table}.member_id)"),
            ]);
        }
    }

    public function down(): void {}
};
