<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Akun global baru: Utang SHU Anggota, Pendapatan Denda dan Provisi/Administrasi Pinjaman. */
    private const NEW_ACCOUNTS = [
        ['code' => '2117', 'name' => 'Utang SHU Anggota', 'account_type' => 'liability', 'category' => 'Kewajiban Jk Pendek', 'cash_flow_category' => 'financing', 'order' => 49],
        ['code' => '4112', 'name' => 'Pendapatan Denda Pinjaman', 'account_type' => 'revenue', 'category' => 'Pendapatan Operasional', 'cash_flow_category' => 'operating', 'order' => 74],
        ['code' => '4113', 'name' => 'Pendapatan Provisi dan Administrasi Pinjaman', 'account_type' => 'revenue', 'category' => 'Pendapatan Operasional', 'cash_flow_category' => 'operating', 'order' => 74],
    ];

    /** Utang usaha, bunga, konsinyasi, dan pajak berasal dari kegiatan operasi, bukan pendanaan. */
    private const OPERATING_LIABILITY_CODES = ['2102', '2103', '2104', '2105', '2106', '2107', '2108', '2109', '2110'];

    public function up(): void
    {
        // Instalasi baru mendapat seluruh COA dari seeder; migrasi ini hanya menambal data yang sudah ada.
        if (! DB::table('chart_of_accounts')->whereNull('cooperative_id')->exists()) {
            return;
        }

        foreach (self::NEW_ACCOUNTS as $account) {
            $exists = DB::table('chart_of_accounts')
                ->whereNull('cooperative_id')
                ->where('code', $account['code'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('chart_of_accounts')->insert([
                ...$account,
                'cooperative_id' => null,
                'normal_balance' => 'credit',
                'level' => 1,
                'is_active' => true,
                'is_locked' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('chart_of_accounts')
            ->whereNull('cooperative_id')
            ->whereIn('code', self::OPERATING_LIABILITY_CODES)
            ->update(['cash_flow_category' => 'operating']);
    }

    public function down(): void
    {
        DB::table('chart_of_accounts')
            ->whereNull('cooperative_id')
            ->whereIn('code', self::OPERATING_LIABILITY_CODES)
            ->update(['cash_flow_category' => 'financing']);

        DB::table('chart_of_accounts')
            ->whereNull('cooperative_id')
            ->whereIn('code', array_column(self::NEW_ACCOUNTS, 'code'))
            ->whereNotIn('id', DB::table('journal_entry_details')->select('chart_of_account_id'))
            ->delete();
    }
};
