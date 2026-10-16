<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lampiran BA/LHP boleh lebih dari satu file (PDF/gambar): string tunggal → array JSON.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->json('attachment_paths')->nullable()->after('notes')->comment('Lampiran BA/LHP (PDF/JPG/PNG), boleh lebih dari satu');
        });

        DB::table('cooperative_monitorings')
            ->whereNotNull('attachment_path')
            ->where('attachment_path', '!=', '')
            ->orderBy('id')
            ->each(function (object $row): void {
                DB::table('cooperative_monitorings')
                    ->where('id', $row->id)
                    ->update(['attachment_paths' => json_encode([$row->attachment_path])]);
            });

        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn('attachment_path');
        });
    }

    public function down(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('notes')->comment('Scan LHP/Berita Acara');
        });

        DB::table('cooperative_monitorings')
            ->whereNotNull('attachment_paths')
            ->orderBy('id')
            ->each(function (object $row): void {
                $paths = json_decode((string) $row->attachment_paths, true);

                DB::table('cooperative_monitorings')
                    ->where('id', $row->id)
                    ->update(['attachment_path' => is_array($paths) ? ($paths[0] ?? null) : null]);
            });

        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn('attachment_paths');
        });
    }
};
