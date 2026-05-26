<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicatePairs = DB::table('saving_accounts')
            ->select('member_id', 'saving_type_id', DB::raw('MIN(id) as keep_id'))
            ->groupBy('member_id', 'saving_type_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicatePairs as $pair) {
            DB::table('saving_accounts')
                ->where('member_id', $pair->member_id)
                ->where('saving_type_id', $pair->saving_type_id)
                ->where('id', '!=', $pair->keep_id)
                ->delete();
        }

        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->unique(['member_id', 'saving_type_id'], 'uniq_saving_accounts_member_type');
        });
    }

    public function down(): void
    {
        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->dropUnique('uniq_saving_accounts_member_type');
        });
    }
};
