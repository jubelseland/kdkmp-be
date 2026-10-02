<?php

use App\Enums\Affiliation;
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
        Schema::table('users', function (Blueprint $table) {
            $table->string('affiliation', 32)
                ->default(Affiliation::Cooperative->value)
                ->after('cooperative_id');
        });

        DB::table('users')
            ->whereNull('cooperative_id')
            ->update(['affiliation' => Affiliation::Ops->value]);

        DB::table('users')
            ->whereNotNull('cooperative_id')
            ->update(['affiliation' => Affiliation::Cooperative->value]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('affiliation');
        });
    }
};
