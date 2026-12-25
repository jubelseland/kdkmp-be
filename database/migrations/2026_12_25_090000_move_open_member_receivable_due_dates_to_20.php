<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Jatuh tempo belanja kredit berubah dari tanggal 25 ke tanggal 20. Tagihan yang masih terbuka ikut dimajukan,
 * kecuali yang tanggal 20-nya sudah lewat: anggota tidak boleh mendadak menunggak karena perubahan ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('member_receivables')
            ->where('status', 'open')
            ->whereRaw('DAY(due_date) = 25')
            ->where('due_date', '>=', today()->addDays(5)->toDateString())
            ->update(['due_date' => DB::raw('DATE_SUB(due_date, INTERVAL 5 DAY)')]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: tagihan yang dimajukan tidak bisa dibedakan dari tagihan baru bertanggal 20.
    }
};
