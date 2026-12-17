<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penarikan tunai tidak butuh rekening tujuan.
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            $table->unsignedBigInteger('member_bank_account_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            $table->unsignedBigInteger('member_bank_account_id')->nullable(false)->change();
        });
    }
};
