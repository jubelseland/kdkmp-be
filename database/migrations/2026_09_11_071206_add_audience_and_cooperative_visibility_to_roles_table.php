<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('audience', 32)
                ->default('cooperative')
                ->after('guard_name');

            $table->index('audience');
        });

        Schema::create('cooperative_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('cooperative_id')->constrained('cooperatives')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'cooperative_id']);
        });

        $platformRoles = ['pembina', 'pimpinan'];
        $opsRoles = [
            (string) config('filament-shield.super_admin.name', 'super_admin'),
        ];

        DB::table('roles')
            ->whereIn('name', $platformRoles)
            ->update(['audience' => 'platform']);

        DB::table('roles')
            ->whereIn('name', $opsRoles)
            ->update(['audience' => 'ops']);
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_role');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropIndex(['audience']);
            $table->dropColumn('audience');
        });
    }
};
