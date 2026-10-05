<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel kini dipakai sebagai reservasi customerNo VA dinamis (8 + YYMMDD + 5 digit acak);
     * unique index menjamin satu nomor tidak pernah dibagikan dua kali. Baris lama (sequence) bernilai null.
     */
    public function up(): void
    {
        Schema::table('btn_va_number_sequences', function (Blueprint $table) {
            $table->string('customer_no', 12)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('btn_va_number_sequences', function (Blueprint $table) {
            $table->dropUnique(['customer_no']);
            $table->dropColumn('customer_no');
        });
    }
};
