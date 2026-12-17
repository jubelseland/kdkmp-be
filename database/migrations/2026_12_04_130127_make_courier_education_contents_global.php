<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pusat Edukasi Kurir jadi konten global yang dikelola pembina di panel dinas.
     * Konten lama milik koperasi tetap dipertahankan dan berlaku untuk semua kurir.
     */
    public function up(): void
    {
        if (Schema::hasColumn('courier_education_contents', 'cooperative_id')) {
            Schema::table('courier_education_contents', function (Blueprint $table): void {
                $table->dropForeign(['cooperative_id']);
                $table->dropUnique(['cooperative_id', 'slug']);
                $table->dropIndex(['cooperative_id', 'status']);
                $table->dropColumn('cooperative_id');
            });
        }

        $this->deduplicateSlugs();

        Schema::table('courier_education_contents', function (Blueprint $table): void {
            $table->unique('slug');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('courier_education_contents', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropIndex(['status']);
            $table->foreignId('cooperative_id')->nullable()->after('id')->constrained('cooperatives')->cascadeOnDelete();
            $table->index(['cooperative_id', 'status']);
            $table->unique(['cooperative_id', 'slug']);
        });
    }

    /**
     * Slug sebelumnya hanya unik per koperasi; beri akhiran angka pada duplikat agar bisa unik global.
     */
    private function deduplicateSlugs(): void
    {
        $duplicateSlugs = DB::table('courier_education_contents')
            ->select('slug')
            ->groupBy('slug')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('slug');

        foreach ($duplicateSlugs as $slug) {
            $ids = DB::table('courier_education_contents')
                ->where('slug', $slug)
                ->orderBy('id')
                ->pluck('id')
                ->skip(1);

            foreach ($ids as $id) {
                $counter = 1;

                do {
                    $candidate = $slug.'-'.$counter;
                    $counter++;
                } while (DB::table('courier_education_contents')->where('slug', $candidate)->exists());

                DB::table('courier_education_contents')->where('id', $id)->update(['slug' => $candidate]);
            }
        }
    }
};
