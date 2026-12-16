<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['orders', 'carts', 'member_addresses', 'payment_gateway_sessions'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('user_id')->nullable()->after('member_id')->constrained()->nullOnDelete();
                $table->unsignedBigInteger('member_id')->nullable()->change();
            });
        }
    }

    /**
     * member_id dibiarkan boleh kosong: data pelanggan umum tidak punya anggota.
     */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('user_id');
            });
        }
    }
};
