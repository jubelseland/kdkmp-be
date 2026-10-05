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
        Schema::create('cooperative_monitoring_findings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cooperative_monitoring_id');
            $table->string('aspect', 40);
            $table->text('finding');
            $table->text('recommendation');
            $table->string('status', 20)->default('open');
            $table->date('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('cooperative_monitoring_id', 'coop_mon_findings_mon_fk')
                ->references('id')
                ->on('cooperative_monitorings')
                ->cascadeOnDelete();
            $table->foreign('completed_by', 'coop_mon_findings_completed_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->index(['status', 'cooperative_monitoring_id'], 'coop_mon_findings_status_mon_idx');
            $table->index('aspect', 'coop_mon_findings_aspect_idx');
        });

        if (! Schema::hasColumn('cooperative_monitorings', 'findings')) {
            return;
        }

        $rows = DB::table('cooperative_monitorings')
            ->whereNotNull('findings')
            ->orderBy('id')
            ->get(['id', 'findings']);

        $now = now();

        foreach ($rows as $row) {
            $payload = json_decode((string) $row->findings, true);

            if (! is_array($payload)) {
                continue;
            }

            foreach (array_values($payload) as $index => $item) {
                if (! is_array($item) || blank($item['finding'] ?? null)) {
                    continue;
                }

                $status = in_array(($item['status'] ?? null), ['open', 'done'], true)
                    ? $item['status']
                    : 'open';

                DB::table('cooperative_monitoring_findings')->insert([
                    'cooperative_monitoring_id' => $row->id,
                    'aspect' => (string) ($item['aspect'] ?? 'tata_kelola'),
                    'finding' => (string) $item['finding'],
                    'recommendation' => (string) ($item['recommendation'] ?? ''),
                    'status' => $status,
                    'completed_at' => $status === 'done'
                        ? ($item['completed_at'] ?? $now->toDateString())
                        : null,
                    'completed_by' => null,
                    'sort' => $index,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn('findings');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->json('findings')->nullable()->after('shu_override');
        });

        $grouped = DB::table('cooperative_monitoring_findings')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->groupBy('cooperative_monitoring_id');

        foreach ($grouped as $monitoringId => $items) {
            $payload = $items->map(fn ($item): array => [
                'aspect' => $item->aspect,
                'finding' => $item->finding,
                'recommendation' => $item->recommendation,
                'status' => $item->status,
                'completed_at' => $item->completed_at,
            ])->values()->all();

            DB::table('cooperative_monitorings')
                ->where('id', $monitoringId)
                ->update(['findings' => json_encode($payload)]);
        }

        Schema::dropIfExists('cooperative_monitoring_findings');
    }
};
