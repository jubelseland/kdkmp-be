<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('reversal_of_id')->nullable()->after('reference_id')->index();
        });

        // Pembalik manual: reference menunjuk jurnal asli.
        DB::table('journal_entries')
            ->where('reference_type', 'journal_entry')
            ->whereNotNull('reference_id')
            ->update(['reversal_of_id' => DB::raw('reference_id')]);

        // Pembalik otomatis lama hanya dikenali dari teks "Pembalikan" pada catatan. Asli = jurnal paling awal
        // dengan referensi yang sama yang bukan pembalik.
        DB::table('journal_entries')
            ->where('notes', 'like', '%Pembalikan%')
            ->where('reference_type', '!=', 'journal_entry')
            ->whereNull('reversal_of_id')
            ->orderBy('id')
            ->each(function (object $reversal): void {
                $originalId = DB::table('journal_entries')
                    ->where('reference_type', $reversal->reference_type)
                    ->where('reference_id', $reversal->reference_id)
                    ->where('id', '<', $reversal->id)
                    ->where(fn ($query) => $query->whereNull('notes')->orWhere('notes', 'not like', '%Pembalikan%'))
                    ->orderBy('id')
                    ->value('id');

                if ($originalId) {
                    DB::table('journal_entries')->where('id', $reversal->id)->update(['reversal_of_id' => $originalId]);
                }
            });

        // Jurnal asli yang sudah punya pembalik ditandai sudah dibalik, supaya tidak bisa dibalik dua kali.
        DB::table('journal_entries as o')
            ->join('journal_entries as r', 'r.reversal_of_id', '=', 'o.id')
            ->whereNull('o.reversed_at')
            ->update(['o.reversed_at' => DB::raw('r.created_at')]);
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropColumn('reversal_of_id');
        });
    }
};
