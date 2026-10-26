<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Status "cancelled" untuk transaksi yang VA-nya kedaluwarsa/gagal (bukan ditolak admin),
     * agar tidak memicu notifikasi penolakan dan tidak mengunci tagihan.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE program_transactions MODIFY COLUMN confirmation_status ENUM('pending', 'confirmed', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Status konfirmasi'");
        DB::statement("ALTER TABLE loan_payments MODIFY COLUMN status ENUM('pending', 'confirmed', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("UPDATE program_transactions SET confirmation_status = 'rejected' WHERE confirmation_status = 'cancelled'");
        DB::statement("UPDATE loan_payments SET status = 'rejected' WHERE status = 'cancelled'");
        DB::statement("ALTER TABLE program_transactions MODIFY COLUMN confirmation_status ENUM('pending', 'confirmed', 'rejected') NOT NULL DEFAULT 'pending' COMMENT 'Status konfirmasi'");
        DB::statement("ALTER TABLE loan_payments MODIFY COLUMN status ENUM('pending', 'confirmed', 'rejected') NOT NULL DEFAULT 'pending'");
    }
};
