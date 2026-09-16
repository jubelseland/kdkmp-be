<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateUserIds = DB::table('members')
            ->select('user_id')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->havingRaw('count(*) > 1')
            ->pluck('user_id');

        foreach ($duplicateUserIds as $userId) {
            $memberIds = DB::table('members')
                ->where('user_id', $userId)
                ->orderBy('id')
                ->pluck('id');

            DB::table('members')
                ->whereIn('id', $memberIds->skip(1)->all())
                ->update(['user_id' => null]);
        }

        Schema::table('members', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }
};
