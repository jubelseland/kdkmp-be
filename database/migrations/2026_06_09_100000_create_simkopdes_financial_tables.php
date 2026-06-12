<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Template akun laporan keuangan SIMKOPDES (standar KDKMP) — referensi, di-seed.
        Schema::create('simkopdes_financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('section', 8)->comment('bs = posisi keuangan, is = laba rugi');
            $table->string('account_code', 32);
            $table->string('account_name');
            $table->boolean('is_amount')->default(true)->comment('false = baris header tanpa nilai');
            $table->string('normal', 8)->nullable()->comment('debit/credit untuk roll-up nilai');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['section', 'account_code']);
            $table->index('sort_order');
        });

        // Pemetaan akun SIMKOPDES → kode COA KDMP (editable lewat UI superadmin).
        Schema::create('simkopdes_financial_account_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('simkopdes_financial_account_id');
            $table->foreignId('cooperative_id')
                ->nullable()
                ->comment('null = default/global untuk semua koperasi');
            $table->string('coa_code', 50)->comment('Kode COA KDMP yang dijumlahkan ke akun SIMKOPDES');
            $table->timestamps();

            $table->foreign('simkopdes_financial_account_id', 'simkopdes_fin_map_account_fk')
                ->references('id')->on('simkopdes_financial_accounts')
                ->cascadeOnDelete();
            $table->foreign('cooperative_id', 'simkopdes_fin_map_coop_fk')
                ->references('id')->on('cooperatives')
                ->cascadeOnDelete();

            $table->unique(
                ['simkopdes_financial_account_id', 'cooperative_id', 'coa_code'],
                'simkopdes_fin_map_unique',
            );
            $table->index(['simkopdes_financial_account_id', 'cooperative_id'], 'simkopdes_fin_map_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simkopdes_financial_account_mappings');
        Schema::dropIfExists('simkopdes_financial_accounts');
    }
};
