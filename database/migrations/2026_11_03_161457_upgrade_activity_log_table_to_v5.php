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
        $connection = config('activitylog.database_connection');
        $table = config('activitylog.table_name');

        if (! Schema::connection($connection)->hasColumn($table, 'attribute_changes')) {
            Schema::connection($connection)->table($table, function (Blueprint $table): void {
                $table->json('attribute_changes')->nullable()->after('causer_id');
            });
        }

        DB::connection($connection)->table($table)
            ->where(function ($query): void {
                $query->whereNotNull('properties->attributes')
                    ->orWhereNotNull('properties->old');
            })
            ->eachById(function (object $row) use ($connection, $table): void {
                $properties = json_decode($row->properties, true) ?? [];
                $changes = array_intersect_key($properties, array_flip(['attributes', 'old']));
                $remaining = array_diff_key($properties, array_flip(['attributes', 'old']));

                DB::connection($connection)->table($table)->where('id', $row->id)->update([
                    'attribute_changes' => $changes === [] ? null : json_encode($changes),
                    'properties' => $remaining === [] ? null : json_encode($remaining),
                ]);
            });

        if (Schema::connection($connection)->hasColumn($table, 'batch_uuid')) {
            Schema::connection($connection)->table($table, function (Blueprint $table): void {
                $table->dropColumn('batch_uuid');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $connection = config('activitylog.database_connection');
        $table = config('activitylog.table_name');

        DB::connection($connection)->table($table)
            ->whereNotNull('attribute_changes')
            ->eachById(function (object $row) use ($connection, $table): void {
                $properties = json_decode($row->properties ?? '[]', true) ?? [];
                $changes = json_decode($row->attribute_changes, true) ?? [];

                DB::connection($connection)->table($table)->where('id', $row->id)->update([
                    'properties' => json_encode($changes + $properties),
                ]);
            });

        Schema::connection($connection)->table($table, function (Blueprint $table): void {
            $table->dropColumn('attribute_changes');
            $table->uuid('batch_uuid')->nullable()->after('event');
        });
    }
};
