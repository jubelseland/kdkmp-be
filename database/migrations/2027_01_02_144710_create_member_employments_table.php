<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_employments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->comment('OPD terakhir untuk pensiunan')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index()->comment('pns, pppk, non_asn, atau retired');
            $table->string('nip', 30)->nullable()->index();
            $table->string('grade', 10)->nullable()->comment('Golongan');
            $table->date('service_end_date')->nullable()->comment('Tanggal pensiun atau akhir kontrak');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_employments');
    }
};
