<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->json('photo_paths')->nullable()->after('attachment_paths')->comment('Dokumentasi foto kegiatan monitoring (JPG/PNG)');
        });
    }

    public function down(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn('photo_paths');
        });
    }
};
