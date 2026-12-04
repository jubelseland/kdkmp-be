<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->unique()->constrained()->cascadeOnDelete();
            // Cara cetak bawaan kasir: bluetooth (di browser) atau cable (printer Windows di server).
            $table->string('default_method', 20)->default('bluetooth');
            // Nama printer thermal Windows (share) untuk cetak kabel; kosong = nilai bawaan config/pos.php.
            $table->string('cable_printer_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_settings');
    }
};
