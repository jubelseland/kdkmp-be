<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $duplicateGroups = DB::table('shu_allocation_items')
            ->select('shu_allocation_setting_id', 'shu_allocation_type_id')
            ->whereNotNull('shu_allocation_type_id')
            ->groupBy('shu_allocation_setting_id', 'shu_allocation_type_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $row) {
            $ids = DB::table('shu_allocation_items')
                ->where('shu_allocation_setting_id', $row->shu_allocation_setting_id)
                ->where('shu_allocation_type_id', $row->shu_allocation_type_id)
                ->orderBy('id')
                ->pluck('id');

            if ($ids->count() <= 1) {
                continue;
            }

            $keepId = $ids->shift();
            DB::table('shu_allocation_items')->whereIn('id', $ids->all())->delete();
        }

        Schema::table('shu_allocation_items', function (Blueprint $table) {
            $table->unique(
                ['shu_allocation_setting_id', 'shu_allocation_type_id'],
                'shu_allocation_items_setting_type_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shu_allocation_items', function (Blueprint $table) {
            $table->dropUnique('shu_allocation_items_setting_type_unique');
        });
    }
};
