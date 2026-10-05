<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda transaksi yang dibatalkan otomatis karena VA kedaluwarsa/gagal (bukan oleh admin/anggota):
     * disembunyikan dari riwayat anggota dan di-soft delete setelah masa retensi.
     *
     * @var list<string>
     */
    private array $tables = ['saving_transactions', 'program_transactions', 'loan_payments', 'orders'];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('gateway_cancelled_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['gateway_cancelled_at']);
                $table->dropColumn('gateway_cancelled_at');
            });
        }
    }
};
