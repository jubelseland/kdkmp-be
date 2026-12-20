<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pelunasan belanja kredit lewat saldo Simpanan Sukarela tidak lagi memakai persetujuan tertulis maupun saldo minimal,
 * dan fitur Potong Gaji dihapus.
 *
 * Yang dibersihkan:
 * - kolom `cooperatives.member_credit_min_savings_balance` (pengaturan saldo minimal yang tidak dipakai lagi);
 * - izin `ManagePayroll:MemberCredit` beserta penugasannya ke peran dan pengguna.
 *
 * Yang sengaja dipertahankan sebagai arsip tanpa kode: tabel `member_credit_payroll_batches`,
 * `member_credit_payroll_items`, dan `member_credit_consents`. Pelunasan, alokasi, dan jurnal lama yang memakai potong
 * gaji atau potong simpanan tetap utuh dan terbaca; tabel-tabel ini menyimpan bukti asal-usulnya.
 */
return new class extends Migration
{
    private const PERMISSION = 'ManagePayroll:MemberCredit';

    public function up(): void
    {
        if (Schema::hasColumn('cooperatives', 'member_credit_min_savings_balance')) {
            Schema::table('cooperatives', function (Blueprint $table): void {
                $table->dropColumn('member_credit_min_savings_balance');
            });
        }

        $tables = config('permission.table_names');
        $permissionIds = DB::table($tables['permissions'])->where('name', self::PERMISSION)->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table($tables['role_has_permissions'])->whereIn('permission_id', $permissionIds)->delete();
            DB::table($tables['model_has_permissions'])->whereIn('permission_id', $permissionIds)->delete();
            DB::table($tables['permissions'])->whereIn('id', $permissionIds)->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cooperatives', 'member_credit_min_savings_balance')) {
            Schema::table('cooperatives', function (Blueprint $table): void {
                $table->decimal('member_credit_min_savings_balance', 15, 2)->default(0);
            });
        }

        // Izin dan penugasannya tidak dipulihkan; fiturnya sudah tidak ada.
    }
};
