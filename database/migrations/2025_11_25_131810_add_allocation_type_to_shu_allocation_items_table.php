<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('shu_allocation_items', function (Blueprint $table) {
            $table->enum('allocation_type', ['wajib', 'opsional'])->default('wajib')->after('code')->comment('Tipe alokasi: wajib atau opsional');
            $table->boolean('is_active')->default(true)->after('allocation_type')->comment('Status aktif (untuk kategori opsional bisa dinonaktifkan)');
            $table->foreignId('chart_of_account_id')->nullable()->after('is_active')->constrained('chart_of_accounts')->nullOnDelete()->comment('Mapping ke akun COA');

            $table->index('allocation_type');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shu_allocation_items', function (Blueprint $table) {
            $table->dropForeign(['chart_of_account_id']);
            $table->dropIndex(['allocation_type']);
            $table->dropIndex(['is_active']);
            $table->dropColumn(['allocation_type', 'is_active', 'chart_of_account_id']);
        });
    }
};
